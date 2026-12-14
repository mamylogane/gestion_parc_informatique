
<?php
ob_start();

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/connexion.php';
require_once __DIR__ . '/../../vendor/autoload.php';

verifierRole(['Admin', 'Technicien']);

date_default_timezone_set('Indian/Antananarivo');

// --------------------------------------------------
// FONCTIONS UTILITAIRES
// --------------------------------------------------

function nombre($valeur)
{
    return (int)($valeur ?? 0);
}

function pourcentage($valeur, $total)
{
    if ((int)$total <= 0) {
        return '0,0 %';
    }

    return number_format(
        ((float)$valeur / (float)$total) * 100,
        1,
        ',',
        ''
    ) . ' %';
}

function h($valeur)
{
    return htmlspecialchars(
        (string)($valeur ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/**
 * Ajoute une section avec son tableau au rapport PDF.
 */
function ajouterSectionPdf(&$html, $titre, $entetes, $donnees)
{
    $html .= '<section class="section">';
    $html .= '<h2>' . h($titre) . '</h2>';

    if (empty($donnees)) {
        $html .= '<p class="aucune-donnee">Aucune donnée disponible.</p>';
        $html .= '</section>';
        return;
    }

    $html .= '<table>';
    $html .= '<thead><tr>';

    foreach ($entetes as $entete) {
        $html .= '<th>' . h($entete) . '</th>';
    }

    $html .= '</tr></thead><tbody>';

    foreach ($donnees as $ligne) {
        $html .= '<tr>';

        foreach ($ligne as $valeur) {
            $html .= '<td>' . h($valeur) . '</td>';
        }

        $html .= '</tr>';
    }

    $html .= '</tbody></table>';
    $html .= '</section>';
}

// --------------------------------------------------
// INITIALISATION DES DONNÉES
// --------------------------------------------------

$stats = [];
$stocksFaibles = [];
$materielsParService = [];
$incidentsMensuels = [];
$maintenancesProchaines = [];

try {

    // --------------------------------------------------
    // 1. MATÉRIELS
    // --------------------------------------------------

    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN etat = 'Fonctionnel' THEN 1 ELSE 0 END) AS fonctionnel,
            SUM(CASE WHEN etat = 'A_reparer' THEN 1 ELSE 0 END) AS a_reparer,
            SUM(CASE WHEN etat = 'Hors_service' THEN 1 ELSE 0 END) AS hors_service,
            SUM(CASE
                WHEN systeme_exploitation LIKE '%Windows XP%'
                THEN 1 ELSE 0
            END) AS windows_xp
        FROM materiel
    ");

    $stats['materiel'] = $stmt->fetch(PDO::FETCH_ASSOC);

    // --------------------------------------------------
    // 2. INCIDENTS
    // --------------------------------------------------

    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN statut = 'Signale' THEN 1 ELSE 0 END) AS signale,
            SUM(CASE WHEN statut = 'En_cours' THEN 1 ELSE 0 END) AS en_cours,
            SUM(CASE WHEN statut = 'Resolu' THEN 1 ELSE 0 END) AS resolu,
            SUM(CASE WHEN statut = 'Cloture' THEN 1 ELSE 0 END) AS cloture,
            SUM(CASE WHEN priorite = 'Critique' THEN 1 ELSE 0 END) AS critique,
            SUM(CASE WHEN priorite = 'Haute' THEN 1 ELSE 0 END) AS haute,
            SUM(CASE WHEN priorite = 'Moyenne' THEN 1 ELSE 0 END) AS moyenne,
            SUM(CASE WHEN priorite = 'Basse' THEN 1 ELSE 0 END) AS basse
        FROM incident
    ");

    $stats['incident'] = $stmt->fetch(PDO::FETCH_ASSOC);

    // --------------------------------------------------
    // 3. DÉLAI MOYEN DE RÉSOLUTION
    // --------------------------------------------------

    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total_resolus,
            AVG(
                TIMESTAMPDIFF(
                    MINUTE,
                    date_signalement,
                    date_resolution
                )
            ) AS moyenne_minutes
        FROM incident
        WHERE date_resolution IS NOT NULL
          AND date_resolution >= date_signalement
    ");

    $stats['delai_resolution'] = $stmt->fetch(PDO::FETCH_ASSOC);

    // --------------------------------------------------
    // 4. INTERVENTIONS
    // --------------------------------------------------

    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN statut = 'En_cours' THEN 1 ELSE 0 END) AS en_cours,
            SUM(CASE WHEN statut = 'Termine' THEN 1 ELSE 0 END) AS termine,
            SUM(CASE WHEN statut = 'Planifie' THEN 1 ELSE 0 END) AS planifie,
            SUM(CASE WHEN type_intervention = 'Corrective' THEN 1 ELSE 0 END) AS corrective,
            SUM(CASE WHEN type_intervention = 'Preventive' THEN 1 ELSE 0 END) AS preventive
        FROM intervention
    ");

    $stats['intervention'] = $stmt->fetch(PDO::FETCH_ASSOC);

    // --------------------------------------------------
    // 5. PLANNING DE MAINTENANCE
    // --------------------------------------------------

    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN statut = 'Planifie' THEN 1 ELSE 0 END) AS planifie,
            SUM(CASE WHEN statut = 'En_cours' THEN 1 ELSE 0 END) AS en_cours,
            SUM(CASE WHEN statut = 'Termine' THEN 1 ELSE 0 END) AS termine,
            SUM(CASE WHEN statut = 'Suspendu' THEN 1 ELSE 0 END) AS suspendu,

            SUM(CASE
                WHEN prochaine_date < CURDATE()
                 AND statut IN ('Planifie', 'En_cours')
                THEN 1 ELSE 0
            END) AS retard,

            SUM(CASE
                WHEN prochaine_date BETWEEN CURDATE()
                    AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                 AND statut IN ('Planifie', 'En_cours')
                THEN 1 ELSE 0
            END) AS a_venir

        FROM planning_maintenance
    ");

    $stats['planning'] = $stmt->fetch(PDO::FETCH_ASSOC);

    // --------------------------------------------------
    // 6. CONSOMMABLES
    // --------------------------------------------------

    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE
                WHEN stock_actuel <= stock_minimum
                THEN 1 ELSE 0
            END) AS stock_faible,
            SUM(CASE
                WHEN stock_actuel = 0
                THEN 1 ELSE 0
            END) AS rupture
        FROM consommable
    ");

    $stats['consommable'] = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt = $pdo->query("
        SELECT
            nom_consommable,
            type_consommable,
            stock_actuel,
            stock_minimum
        FROM consommable
        WHERE stock_actuel <= stock_minimum
        ORDER BY stock_actuel ASC, nom_consommable ASC
        LIMIT 50
    ");

    $stocksFaibles = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // --------------------------------------------------
    // 7. MOUVEMENTS DES 30 DERNIERS JOURS
    // --------------------------------------------------

    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,

            SUM(CASE
                WHEN type_mouvement = 'Entree'
                THEN 1 ELSE 0
            END) AS entrees,

            SUM(CASE
                WHEN type_mouvement = 'Sortie'
                THEN 1 ELSE 0
            END) AS sorties,

            COALESCE(SUM(CASE
                WHEN type_mouvement = 'Entree'
                THEN quantite ELSE 0
            END), 0) AS qte_entrees,

            COALESCE(SUM(CASE
                WHEN type_mouvement = 'Sortie'
                THEN quantite ELSE 0
            END), 0) AS qte_sorties

        FROM mouvement_consommable
        WHERE date_mouvement >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");

    $stats['mouvements'] = $stmt->fetch(PDO::FETCH_ASSOC);

    // --------------------------------------------------
    // 8. UTILISATEURS
    // --------------------------------------------------

    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN role = 'Admin' THEN 1 ELSE 0 END) AS admin,
            SUM(CASE WHEN role = 'Technicien' THEN 1 ELSE 0 END) AS technicien,
            SUM(CASE WHEN role = 'Agent' THEN 1 ELSE 0 END) AS agent
        FROM utilisateur
    ");

    $stats['utilisateur'] = $stmt->fetch(PDO::FETCH_ASSOC);

    // --------------------------------------------------
    // 9. COMPOSANTS
    // --------------------------------------------------

    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN etat = 'Fonctionnel' THEN 1 ELSE 0 END) AS fonctionnel,
            SUM(CASE WHEN etat = 'Defectueux' THEN 1 ELSE 0 END) AS defectueux,
            SUM(CASE WHEN etat = 'Absent' THEN 1 ELSE 0 END) AS absent
        FROM composant
    ");

    $stats['composant'] = $stmt->fetch(PDO::FETCH_ASSOC);

    // --------------------------------------------------
    // 10. SERVICES
    // --------------------------------------------------

    $stmt = $pdo->query("
        SELECT COUNT(*) AS total
        FROM service
    ");

    $stats['service'] = $stmt->fetch(PDO::FETCH_ASSOC);

    // --------------------------------------------------
    // 11. MATÉRIEL PAR SERVICE
    // --------------------------------------------------

    $stmt = $pdo->query("
        SELECT
            s.nom_service,
            COUNT(m.id_materiel) AS total,

            SUM(CASE
                WHEN m.etat = 'Fonctionnel'
                THEN 1 ELSE 0
            END) AS fonctionnel,

            SUM(CASE
                WHEN m.etat = 'A_reparer'
                THEN 1 ELSE 0
            END) AS a_reparer,

            SUM(CASE
                WHEN m.etat = 'Hors_service'
                THEN 1 ELSE 0
            END) AS hors_service

        FROM service s
        LEFT JOIN materiel m
            ON m.id_service = s.id_service

        GROUP BY s.id_service, s.nom_service
        ORDER BY total DESC, s.nom_service ASC
    ");

    $materielsParService = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // --------------------------------------------------
    // 12. ÉVOLUTION DES INCIDENTS SUR 12 MOIS
    // --------------------------------------------------

    $stmt = $pdo->query("
        SELECT
            DATE_FORMAT(date_signalement, '%Y-%m') AS mois,
            COUNT(*) AS total
        FROM incident
        WHERE date_signalement >= DATE_FORMAT(
            DATE_SUB(CURDATE(), INTERVAL 11 MONTH),
            '%Y-%m-01'
        )
        GROUP BY DATE_FORMAT(date_signalement, '%Y-%m')
        ORDER BY mois ASC
    ");

    $resultatsMensuels = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $periode = new DateTime('first day of this month');
    $periode->modify('-11 months');

    $donneesMois = [];

    for ($i = 0; $i < 12; $i++) {
        $cle = $periode->format('Y-m');

        $donneesMois[$cle] = [
            'mois' => $periode->format('m/Y'),
            'total' => 0
        ];

        $periode->modify('+1 month');
    }

    foreach ($resultatsMensuels as $ligneMois) {
        if (isset($donneesMois[$ligneMois['mois']])) {
            $donneesMois[$ligneMois['mois']]['total'] =
                nombre($ligneMois['total']);
        }
    }

    $incidentsMensuels = array_values($donneesMois);

    // --------------------------------------------------
    // 13. MAINTENANCES EN RETARD ET À VENIR
    // --------------------------------------------------

    $stmt = $pdo->query("
        SELECT
            p.type_tache,
            p.prochaine_date,
            p.statut,
            s.nom_service,
            m.numero_inventaire

        FROM planning_maintenance p

        INNER JOIN service s
            ON s.id_service = p.id_service

        LEFT JOIN materiel m
            ON m.id_materiel = p.id_materiel

        WHERE p.statut IN ('Planifie', 'En_cours')
          AND p.prochaine_date <= DATE_ADD(
              CURDATE(),
              INTERVAL 30 DAY
          )

        ORDER BY
            ABS(DATEDIFF(p.prochaine_date, CURDATE())) ASC,
            p.prochaine_date ASC

        LIMIT 50
    ");

    $maintenancesProchaines = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {

    error_log(
        'Erreur export statistiques : ' .
        $ex->getMessage() . "\n" .
        $ex->getTraceAsString()
    );

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Location: statistiques.php?erreur=export');
    exit;
}

// --------------------------------------------------
// CONSTRUCTION DU RAPPORT HTML
// --------------------------------------------------

try {

    $dateGeneration = date('d/m/Y à H:i');

    $nomUtilisateur = trim(
        ($_SESSION['user_prenom'] ?? '') . ' ' .
        ($_SESSION['user_nom'] ?? '')
    );

    $totalMat = nombre($stats['materiel']['total']);
    $totalInc = nombre($stats['incident']['total']);
    $totalInt = nombre($stats['intervention']['total']);
    $totalPlan = nombre($stats['planning']['total']);
    $totalComp = nombre($stats['composant']['total']);

    $html = '
    <!DOCTYPE html>
    <html lang="fr">
    <head>
        <meta charset="UTF-8">

        <style>
            @page {
                margin: 35px 35px 55px 35px;
            }

            body {
                font-family: DejaVu Sans, sans-serif;
                font-size: 9px;
                color: #263445;
                line-height: 1.45;
            }

            .entete {
                text-align: center;
                border-bottom: 3px solid #183153;
                padding-bottom: 12px;
                margin-bottom: 18px;
            }

            .entete h1 {
                color: #183153;
                font-size: 19px;
                margin: 0 0 7px 0;
            }

            .entete h3 {
                color: #527A9B;
                font-size: 12px;
                margin: 0 0 8px 0;
            }

            .entete p {
                color: #526171;
                font-size: 8px;
                margin: 3px 0;
            }

            .indicateurs {
                width: 100%;
                border-collapse: separate;
                border-spacing: 6px;
                margin-bottom: 18px;
            }

            .indicateurs td {
                width: 20%;
                text-align: center;
                padding: 9px 4px;
                background: #F1F5F9;
                border: 1px solid #D5DEE8;
            }

            .indicateur-titre {
                display: block;
                background: #527A9B;
                color: #FFFFFF;
                font-weight: bold;
                padding: 6px 2px;
                font-size: 8px;
            }

            .indicateur-valeur {
                display: block;
                color: #183153;
                font-size: 20px;
                font-weight: bold;
                padding: 8px 2px;
            }

            .section {
                margin-top: 15px;
                page-break-inside: auto;
            }

            .section h2 {
                background: #183153;
                color: #FFFFFF;
                font-size: 10px;
                padding: 7px 9px;
                margin: 0 0 7px 0;
            }

            table {
                width: 100%;
                border-collapse: collapse;
                margin-bottom: 8px;
            }

            thead {
                display: table-header-group;
            }

            tr {
                page-break-inside: avoid;
            }

            th {
                background: #527A9B;
                color: #FFFFFF;
                font-weight: bold;
                text-align: left;
                padding: 6px;
                border: 1px solid #D5DEE8;
            }

            td {
                padding: 5px 6px;
                border: 1px solid #E0E6ED;
                vertical-align: middle;
            }

            tbody tr:nth-child(even) {
                background: #F1F5F9;
            }

            .aucune-donnee {
                color: #7B8794;
                font-style: italic;
                background: #F4F6F8;
                padding: 9px;
                border: 1px solid #E0E6ED;
            }

            .fin-rapport {
                text-align: center;
                color: #183153;
                font-weight: bold;
                font-style: italic;
                margin-top: 25px;
                padding-top: 10px;
                border-top: 1px solid #D5DEE8;
            }

            .pied {
                text-align: center;
                color: #526171;
                font-size: 8px;
                margin-top: 8px;
            }
        </style>
    </head>

    <body>

        <div class="entete">
            <h1>RAPPORT STATISTIQUE DU PARC INFORMATIQUE</h1>
            <h3>DSIC — Ministère du Tourisme et de l’Artisanat</h3>
            <p>Généré le ' . h($dateGeneration) . '</p>
            <p>Par : ' . h($nomUtilisateur) . '</p>
        </div>

        <table class="indicateurs">
            <tr>
                <td>
                    <span class="indicateur-titre">MATÉRIELS</span>
                    <span class="indicateur-valeur">' . $totalMat . '</span>
                </td>
                <td>
                    <span class="indicateur-titre">INCIDENTS</span>
                    <span class="indicateur-valeur">' . $totalInc . '</span>
                </td>
                <td>
                    <span class="indicateur-titre">INTERVENTIONS</span>
                    <span class="indicateur-valeur">' . $totalInt . '</span>
                </td>
                <td>
                    <span class="indicateur-titre">UTILISATEURS</span>
                    <span class="indicateur-valeur">' . nombre($stats['utilisateur']['total']) . '</span>
                </td>
                <td>
                    <span class="indicateur-titre">SERVICES</span>
                    <span class="indicateur-valeur">' . nombre($stats['service']['total']) . '</span>
                </td>
            </tr>
        </table>
    ';

    // --------------------------------------------------
    // ÉTAT DU MATÉRIEL
    // --------------------------------------------------

    ajouterSectionPdf(
        $html,
        'ÉTAT DU MATÉRIEL',
        ['État', 'Nombre', 'Pourcentage'],
        [
            [
                'Fonctionnel',
                nombre($stats['materiel']['fonctionnel']),
                pourcentage($stats['materiel']['fonctionnel'], $totalMat)
            ],
            [
                'À réparer',
                nombre($stats['materiel']['a_reparer']),
                pourcentage($stats['materiel']['a_reparer'], $totalMat)
            ],
            [
                'Hors service',
                nombre($stats['materiel']['hors_service']),
                pourcentage($stats['materiel']['hors_service'], $totalMat)
            ],
            [
                'Postes Windows XP (obsolètes)',
                nombre($stats['materiel']['windows_xp']),
                ''
            ]
        ]
    );

    // --------------------------------------------------
    // INCIDENTS PAR STATUT
    // --------------------------------------------------

    ajouterSectionPdf(
        $html,
        'INCIDENTS PAR STATUT',
        ['Statut', 'Nombre', 'Pourcentage'],
        [
            [
                'Signalé',
                nombre($stats['incident']['signale']),
                pourcentage($stats['incident']['signale'], $totalInc)
            ],
            [
                'En cours',
                nombre($stats['incident']['en_cours']),
                pourcentage($stats['incident']['en_cours'], $totalInc)
            ],
            [
                'Résolu',
                nombre($stats['incident']['resolu']),
                pourcentage($stats['incident']['resolu'], $totalInc)
            ],
            [
                'Clôturé',
                nombre($stats['incident']['cloture']),
                pourcentage($stats['incident']['cloture'], $totalInc)
            ]
        ]
    );

    // --------------------------------------------------
    // INCIDENTS PAR PRIORITÉ
    // --------------------------------------------------

    ajouterSectionPdf(
        $html,
        'INCIDENTS PAR PRIORITÉ',
        ['Priorité', 'Nombre'],
        [
            ['Critique', nombre($stats['incident']['critique'])],
            ['Haute', nombre($stats['incident']['haute'])],
            ['Moyenne', nombre($stats['incident']['moyenne'])],
            ['Basse', nombre($stats['incident']['basse'])]
        ]
    );

    // --------------------------------------------------
    // DÉLAI MOYEN DE RÉSOLUTION
    // --------------------------------------------------

    $totalResolus = nombre(
        $stats['delai_resolution']['total_resolus']
    );

    if ($totalResolus > 0) {

        $moyenneMinutes = (int)round(
            (float)$stats['delai_resolution']['moyenne_minutes']
        );

        $joursMoyens = intdiv($moyenneMinutes, 1440);
        $heuresRestantes = intdiv($moyenneMinutes % 1440, 60);
        $minutesRestantes = $moyenneMinutes % 60;

        if ($joursMoyens > 0) {
            $delaiTexte = $joursMoyens . ' j ' .
                $heuresRestantes . ' h';
        } elseif ($heuresRestantes > 0) {
            $delaiTexte = $heuresRestantes . ' h ' .
                $minutesRestantes . ' min';
        } else {
            $delaiTexte = $minutesRestantes . ' min';
        }

    } else {
        $delaiTexte = 'Non disponible';
    }

    ajouterSectionPdf(
        $html,
        'DÉLAI MOYEN DE RÉSOLUTION',
        ['Indicateur', 'Valeur'],
        [
            ['Incidents avec date de résolution', $totalResolus],
            ['Délai moyen', $delaiTexte]
        ]
    );

    // --------------------------------------------------
    // INTERVENTIONS PAR STATUT
    // --------------------------------------------------

    ajouterSectionPdf(
        $html,
        'INTERVENTIONS PAR STATUT',
        ['Statut', 'Nombre', 'Pourcentage'],
        [
            [
                'En cours',
                nombre($stats['intervention']['en_cours']),
                pourcentage($stats['intervention']['en_cours'], $totalInt)
            ],
            [
                'Terminé',
                nombre($stats['intervention']['termine']),
                pourcentage($stats['intervention']['termine'], $totalInt)
            ],
            [
                'Planifié',
                nombre($stats['intervention']['planifie']),
                pourcentage($stats['intervention']['planifie'], $totalInt)
            ]
        ]
    );

    // --------------------------------------------------
    // INTERVENTIONS PAR TYPE
    // --------------------------------------------------

    ajouterSectionPdf(
        $html,
        'INTERVENTIONS PAR TYPE',
        ['Type', 'Nombre', 'Pourcentage'],
        [
            [
                'Corrective',
                nombre($stats['intervention']['corrective']),
                pourcentage($stats['intervention']['corrective'], $totalInt)
            ],
            [
                'Préventive',
                nombre($stats['intervention']['preventive']),
                pourcentage($stats['intervention']['preventive'], $totalInt)
            ]
        ]
    );

    // --------------------------------------------------
    // PLANNING DE MAINTENANCE
    // --------------------------------------------------

    ajouterSectionPdf(
        $html,
        'PLANNING DE MAINTENANCE',
        ['Indicateur', 'Nombre', 'Pourcentage'],
        [
            [
                'Planifié',
                nombre($stats['planning']['planifie']),
                pourcentage($stats['planning']['planifie'], $totalPlan)
            ],
            [
                'En cours',
                nombre($stats['planning']['en_cours']),
                pourcentage($stats['planning']['en_cours'], $totalPlan)
            ],
            [
                'Terminé',
                nombre($stats['planning']['termine']),
                pourcentage($stats['planning']['termine'], $totalPlan)
            ],
            [
                'Suspendu',
                nombre($stats['planning']['suspendu']),
                pourcentage($stats['planning']['suspendu'], $totalPlan)
            ],
            [
                'En retard',
                nombre($stats['planning']['retard']),
                ''
            ],
            [
                'À venir (30 jours)',
                nombre($stats['planning']['a_venir']),
                ''
            ]
        ]
    );

    // --------------------------------------------------
    // CONSOMMABLES
    // --------------------------------------------------

    ajouterSectionPdf(
        $html,
        'CONSOMMABLES',
        ['Indicateur', 'Valeur'],
        [
            ['Total', nombre($stats['consommable']['total'])],
            ['Stock faible', nombre($stats['consommable']['stock_faible'])],
            ['Rupture', nombre($stats['consommable']['rupture'])]
        ]
    );

    // --------------------------------------------------
    // STOCKS FAIBLES
    // --------------------------------------------------

    $donneesStocks = [];

    foreach ($stocksFaibles as $stock) {
        $donneesStocks[] = [
            $stock['nom_consommable'],
            $stock['type_consommable'] ?? '',
            nombre($stock['stock_actuel']),
            nombre($stock['stock_minimum'])
        ];
    }

    ajouterSectionPdf(
        $html,
        'CONSOMMABLES À RÉAPPROVISIONNER',
        ['Nom', 'Type', 'Stock actuel', 'Stock minimum'],
        $donneesStocks
    );

    // --------------------------------------------------
    // MOUVEMENTS
    // --------------------------------------------------

    ajouterSectionPdf(
        $html,
        'MOUVEMENTS DES 30 DERNIERS JOURS',
        ['Indicateur', 'Valeur'],
        [
            ['Total mouvements', nombre($stats['mouvements']['total'])],
            ['Entrées (opérations)', nombre($stats['mouvements']['entrees'])],
            ['Sorties (opérations)', nombre($stats['mouvements']['sorties'])],
            ['Quantité entrée', nombre($stats['mouvements']['qte_entrees'])],
            ['Quantité sortie', nombre($stats['mouvements']['qte_sorties'])]
        ]
    );

    // --------------------------------------------------
    // UTILISATEURS
    // --------------------------------------------------

    ajouterSectionPdf(
        $html,
        'UTILISATEURS PAR RÔLE',
        ['Rôle', 'Nombre'],
        [
            ['Admin', nombre($stats['utilisateur']['admin'])],
            ['Technicien', nombre($stats['utilisateur']['technicien'])],
            ['Agent', nombre($stats['utilisateur']['agent'])],
            ['Total', nombre($stats['utilisateur']['total'])]
        ]
    );

    // --------------------------------------------------
    // COMPOSANTS
    // --------------------------------------------------

    ajouterSectionPdf(
        $html,
        'COMPOSANTS PAR ÉTAT',
        ['État', 'Nombre', 'Pourcentage'],
        [
            [
                'Fonctionnel',
                nombre($stats['composant']['fonctionnel']),
                pourcentage($stats['composant']['fonctionnel'], $totalComp)
            ],
            [
                'Défectueux',
                nombre($stats['composant']['defectueux']),
                pourcentage($stats['composant']['defectueux'], $totalComp)
            ],
            [
                'Absent',
                nombre($stats['composant']['absent']),
                pourcentage($stats['composant']['absent'], $totalComp)
            ]
        ]
    );

    // --------------------------------------------------
    // MATÉRIEL PAR SERVICE
    // --------------------------------------------------

    $donneesServices = [];

    foreach ($materielsParService as $service) {
        $donneesServices[] = [
            $service['nom_service'],
            nombre($service['total']),
            nombre($service['fonctionnel']),
            nombre($service['a_reparer']),
            nombre($service['hors_service'])
        ];
    }

    ajouterSectionPdf(
        $html,
        'RÉPARTITION DU MATÉRIEL PAR SERVICE',
        [
            'Service',
            'Total',
            'Fonctionnel',
            'À réparer',
            'Hors service'
        ],
        $donneesServices
    );

    // --------------------------------------------------
    // ÉVOLUTION DES INCIDENTS
    // --------------------------------------------------

    $donneesIncidents = [];

    foreach ($incidentsMensuels as $mois) {
        $donneesIncidents[] = [
            $mois['mois'],
            nombre($mois['total'])
        ];
    }

    ajouterSectionPdf(
        $html,
        'ÉVOLUTION DES INCIDENTS (12 DERNIERS MOIS)',
        ['Mois', 'Nombre d’incidents'],
        $donneesIncidents
    );

    // --------------------------------------------------
    // MAINTENANCES EN RETARD ET À VENIR
    // --------------------------------------------------

    $donneesMaintenances = [];
    $aujourdhui = new DateTime('today');

    foreach ($maintenancesProchaines as $m) {

        $dateM = new DateTime($m['prochaine_date']);

        $enRetard = ($dateM < $aujourdhui) ? 'Oui' : 'Non';

        $donneesMaintenances[] = [
            $m['type_tache'],
            $m['nom_service'],
            $m['numero_inventaire'] ?: 'Non précisé',
            $dateM->format('d/m/Y'),
            $m['statut'],
            $enRetard
        ];
    }

    ajouterSectionPdf(
        $html,
        'MAINTENANCES EN RETARD ET À VENIR (30 JOURS)',
        [
            'Tâche',
            'Service',
            'Matériel',
            'Date prévue',
            'Statut',
            'En retard'
        ],
        $donneesMaintenances
    );

    // --------------------------------------------------
    // FIN DU RAPPORT
    // --------------------------------------------------

    $html .= '
        <div class="fin-rapport">
            Fin du rapport — DSIC
        </div>

        <div class="pied">
            Document généré automatiquement le ' . h($dateGeneration) . '
        </div>

    </body>
    </html>';

    // --------------------------------------------------
    // GÉNÉRATION DU PDF
    // --------------------------------------------------

    $options = new \Dompdf\Options();

    $options->set('isRemoteEnabled', false);
    $options->set('defaultFont', 'DejaVu Sans');
    $options->set('isHtml5ParserEnabled', true);

    $dompdf = new \Dompdf\Dompdf($options);

    $dompdf->loadHtml($html, 'UTF-8');

    $dompdf->setPaper('A4', 'landscape');

    $dompdf->render();

    // Numérotation des pages
    $canvas = $dompdf->getCanvas();

    $canvas->page_text(
        750,
        570,
        "Page {PAGE_NUM} / {PAGE_COUNT}",
        null,
        8,
        [0.32, 0.38, 0.44]
    );

    // --------------------------------------------------
    // TÉLÉCHARGEMENT DU PDF
    // --------------------------------------------------

    $nomFichier = 'rapport_statistique_DSIC_' .
        date('Y-m-d_H-i') . '.pdf';

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (headers_sent($fichier, $numeroLigne)) {
        throw new RuntimeException(
            "Les en-têtes HTTP ont déjà été envoyés dans " .
            $fichier . " à la ligne " . $numeroLigne
        );
    }

    header('Content-Type: application/pdf');

    header(
        'Content-Disposition: attachment; filename="' .
        $nomFichier . '"'
    );

    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');

    echo $dompdf->output();

    exit;

} catch (Throwable $e) {

    error_log(
        'Erreur génération PDF : ' .
        $e->getMessage() . "\n" .
        $e->getTraceAsString()
    );

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code(500);

    echo '<h2>Erreur pendant la génération du PDF</h2>';
    echo '<pre>';
    echo htmlspecialchars(
        $e->getMessage(),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
    echo "\nFichier : " . htmlspecialchars($e->getFile());
    echo "\nLigne : " . $e->getLine();
    echo '</pre>';

    exit;
}

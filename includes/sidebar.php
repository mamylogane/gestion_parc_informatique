
<?php
/**
 * Menu latéral - DSIC
 * À inclure après auth.php, fonction.php et header.php
 *
 * Variable attendue :
 * - $baseUrl : chemin racine du projet (défini dans header.php)
 */

// Récupération du rôle et des droits
$roleSidebar = (string)($_SESSION['user_role'] ?? '');
$isAdminSidebar = ($roleSidebar === 'Admin');
$peutGererSidebar = in_array(
    $roleSidebar,
    ['Admin', 'Technicien'],
    true
);

// Détection de la page active
$scriptActif = basename($_SERVER['SCRIPT_NAME'] ?? '');

$dossierActif = '';
$cheminComplet = str_replace(
    '\\',
    '/',
    $_SERVER['SCRIPT_NAME'] ?? ''
);

if (preg_match('#/pages/([^/]+)/#', $cheminComplet, $m)) {
    $dossierActif = $m[1];
}

/**
 * Génère un lien de menu
 */
if (!function_exists('lienMenu')) {
    function lienMenu($url, $label, $icone, $actif = false, $badge = '')
    {
        $classe = $actif
            ? 'nav-link active fw-semibold'
            : 'nav-link';

        $badgeHtml = $badge !== ''
            ? ' <span class="badge bg-danger rounded-pill ms-1">'
                . e($badge)
                . '</span>'
            : '';

        return '<a class="' . $classe . '" href="' . e($url) . '">'
             . '<span class="me-2">' . $icone . '</span>'
             . e($label)
             . $badgeHtml
             . '</a>';
    }
}

/**
 * Génère un sous-menu
 */
if (!function_exists('sousMenu')) {
    function sousMenu(
        $label,
        $icone,
        $dossier,
        $items,
        $dossierActif,
        $scriptActif
    ) {
        $estOuvert = ($dossierActif === $dossier);

        $classeCollapse = $estOuvert
            ? 'collapse show'
            : 'collapse';

        $classeLink = $estOuvert
            ? 'nav-link active fw-semibold'
            : 'nav-link';

        $rotation = $estOuvert ? 'rotate-180' : '';

        $html = '<li class="nav-item">';

        $html .= '<a class="' . $classeLink . '"
                    data-bs-toggle="collapse"
                    href="#menu-' . e($dossier) . '"
                    role="button"
                    aria-expanded="' . ($estOuvert ? 'true' : 'false') . '"
                    aria-controls="menu-' . e($dossier) . '">';

        $html .= '<span class="me-2">' . $icone . '</span>';
        $html .= e($label);
        $html .= ' <span class="ms-auto small ' . $rotation . '">▼</span>';

        $html .= '</a>';

        $html .= '<div class="' . $classeCollapse . '"
                       id="menu-' . e($dossier) . '">';

        $html .= '<ul class="nav flex-column ms-3 ps-2 border-start">';

        foreach ($items as $item) {
            $fichierItem = basename($item['url'] ?? '');

            $actif = (
                $dossierActif === $dossier
                && $fichierItem === $scriptActif
            );

            $html .= '<li class="nav-item">';

            $html .= lienMenu(
                $item['url'],
                $item['label'],
                '•',
                $actif
            );

            $html .= '</li>';
        }

        $html .= '</ul>';
        $html .= '</div>';
        $html .= '</li>';

        return $html;
    }
}
?>

<!-- SIDEBAR -->
<aside class="sidebar bg-white border-end">

    <div class="sidebar-content p-3">

        <ul class="nav flex-column gap-1">

            <!-- TABLEAU DE BORD -->
            <li class="nav-item">
                <?= lienMenu(
                    $baseUrl . '/dashboard.php',
                    'Tableau de bord',
                    '📊',
                    ($dossierActif === '' && $scriptActif === 'dashboard.php')
                ) ?>
            </li>

            <!-- MATÉRIELS -->
            <?= sousMenu('Matériels', '🖥️', 'materiels', [
                [
                    'url' => $baseUrl . '/pages/materiels/liste.php',
                    'label' => 'Liste'
                ],
                [
                    'url' => $baseUrl . '/pages/materiels/ajouter.php',
                    'label' => 'Ajouter'
                ],
            ], $dossierActif, $scriptActif) ?>

            <!-- INCIDENTS -->
            <?= sousMenu('Incidents', '🚨', 'incidents', [
                [
                    'url' => $baseUrl . '/pages/incidents/liste.php',
                    'label' => 'Liste'
                ],
                [
                    'url' => $baseUrl . '/pages/incidents/ajouter.php',
                    'label' => 'Signaler'
                ],
            ], $dossierActif, $scriptActif) ?>

            <!-- INTERVENTIONS : ADMIN / TECHNICIEN -->
            <?php if ($peutGererSidebar): ?>

                <?= sousMenu('Interventions', '🔧', 'interventions', [
                    [
                        'url' => $baseUrl . '/pages/interventions/liste.php',
                        'label' => 'Liste'
                    ],
                    [
                        'url' => $baseUrl . '/pages/interventions/ajouter.php',
                        'label' => 'Nouvelle'
                    ],
                ], $dossierActif, $scriptActif) ?>

            <?php endif; ?>

            <!-- PLANNING MAINTENANCE -->
            <?= sousMenu('Planning', '📅', 'planning', [
                [
                    'url' => $baseUrl . '/pages/planning/liste.php',
                    'label' => 'Liste'
                ],
                [
                    'url' => $baseUrl . '/pages/planning/ajouter.php',
                    'label' => 'Nouvelle tâche'
                ],
            ], $dossierActif, $scriptActif) ?>

            <!-- CONSOMMABLES -->
            <?= sousMenu('Consommables', '📦', 'consommables', [
                [
                    'url' => $baseUrl . '/pages/consommables/liste.php',
                    'label' => 'Liste'
                ],
                [
                    'url' => $baseUrl . '/pages/consommables/ajouter.php',
                    'label' => 'Ajouter'
                ],
            ], $dossierActif, $scriptActif) ?>

            <!-- MOUVEMENTS -->
            <?= sousMenu('Mouvements', '🔄', 'mouvements', [
                [
                    'url' => $baseUrl . '/pages/mouvements/liste.php',
                    'label' => 'Liste'
                ],
                [
                    'url' => $baseUrl . '/pages/mouvements/entre.php',
                    'label' => 'Entrée'
                ],
                [
                    'url' => $baseUrl . '/pages/mouvements/sortie.php',
                    'label' => 'Sortie'
                ],
            ], $dossierActif, $scriptActif) ?>

            <!-- UTILISATION -->
            <?= sousMenu('Utilisation', '🔗', 'utiliser', [
                [
                    'url' => $baseUrl . '/pages/utiliser/liste.php',
                    'label' => 'Liste'
                ],
                [
                    'url' => $baseUrl . '/pages/utiliser/ajouter.php',
                    'label' => 'Nouvelle association'
                ],
            ], $dossierActif, $scriptActif) ?>

            <!-- COMPOSANTS -->
            <?= sousMenu('Composants', '💾', 'composants', [
                [
                    'url' => $baseUrl . '/pages/composants/liste.php',
                    'label' => 'Liste'
                ],
                [
                    'url' => $baseUrl . '/pages/composants/ajouter.php',
                    'label' => 'Ajouter'
                ],
            ], $dossierActif, $scriptActif) ?>

            <!-- FOURNISSEURS : ADMIN / TECHNICIEN -->
            <?php if ($peutGererSidebar): ?>

                <?= sousMenu('Fournisseurs', '🏭', 'fournisseurs', [
                    [
                        'url' => $baseUrl . '/pages/fournisseurs/liste.php',
                        'label' => 'Liste'
                    ],
                    [
                        'url' => $baseUrl . '/pages/fournisseurs/ajouter.php',
                        'label' => 'Ajouter'
                    ],
                ], $dossierActif, $scriptActif) ?>

            <?php endif; ?>

            <!-- SERVICES : ADMIN / TECHNICIEN -->
            <?php if ($peutGererSidebar): ?>

                <?= sousMenu('Services', '🏢', 'services', [
                    [
                        'url' => $baseUrl . '/pages/services/liste.php',
                        'label' => 'Liste'
                    ],
                    [
                        'url' => $baseUrl . '/pages/services/ajouter.php',
                        'label' => 'Ajouter'
                    ],
                ], $dossierActif, $scriptActif) ?>

            <?php endif; ?>

            <!-- UTILISATEURS : ADMIN UNIQUEMENT -->
            <?php if ($isAdminSidebar): ?>

                <?= sousMenu('Utilisateurs', '👥', 'utilisateurs', [
                    [
                        'url' => $baseUrl . '/pages/utilisateurs/liste.php',
                        'label' => 'Liste'
                    ],
                    [
                        'url' => $baseUrl . '/pages/utilisateurs/ajouter.php',
                        'label' => 'Ajouter'
                    ],
                ], $dossierActif, $scriptActif) ?>

            <?php endif; ?>

            <!-- RAPPORTS : ADMIN / TECHNICIEN -->
            <?php if ($peutGererSidebar): ?>

                <li class="nav-item mt-3">
                    <div class="text-uppercase text-muted small px-2 mb-1">
                        Rapports
                    </div>
                </li>

                <li class="nav-item">
                    <?= lienMenu(
                        $baseUrl . '/pages/rapports/statistiques.php',
                        'Statistiques',
                        '📈',
                        (
                            $dossierActif === 'rapports'
                            && $scriptActif === 'statistiques.php'
                        )
                    ) ?>
                </li>

                <li class="nav-item">
                    <?= lienMenu(
                        $baseUrl . '/pages/rapports/export.php',
                        'Exporter PDF',
                        '⬇️',
                        (
                            $dossierActif === 'rapports'
                            && $scriptActif === 'export.php'
                        )
                    ) ?>
                </li>

            <?php endif; ?>

        </ul>

    </div>

</aside>

<style>
    .sidebar {
        width: 260px;
        min-height: calc(100vh - 70px);
        position: sticky;
        top: 70px;
        box-shadow: 2px 0 8px rgba(0, 0, 0, 0.04);
        flex-shrink: 0;
    }

    .sidebar .nav-link {
        display: flex;
        align-items: center;
        color: #344767;
        padding: 8px 12px;
        border-radius: 6px;
        font-size: 0.92rem;
        transition: background-color 0.15s ease;
    }

    .sidebar .nav-link:hover {
        background-color: #f0f4ff;
        color: #0d6efd;
    }

    .sidebar .nav-link.active {
        background-color: #e7f1ff;
        color: #0d6efd;
    }

    .sidebar .nav-link .badge {
        font-size: 0.7rem;
    }

    .sidebar .border-start {
        border-color: #e9ecef !important;
    }

    .sidebar ul.nav.flex-column .nav-link {
        font-size: 0.85rem;
        padding: 6px 10px;
    }

    .rotate-180 {
        display: inline-block;
        transform: rotate(180deg);
        transition: transform 0.2s ease;
    }

    @media (max-width: 991.98px) {
        .sidebar {
            width: 100%;
            min-height: auto;
            position: static;
            margin-bottom: 20px;
        }
    }
</style>

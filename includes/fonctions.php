
<?php
/**
 * =========================================================
 * FONCTIONS UTILITAIRES GLOBALES - DSIC
 * Projet : Gestion du parc informatique
 * PHP : 8.0.30
 * MariaDB : 10.4.32
 *
 * Helpers communs, validations, sécurité et ENUM SQL.
 * Toutes les fonctions sont protégées contre les
 * redéclarations.
 * =========================================================
 */

// =========================================================
// 1. ÉCHAPPEMENT ET ENTRÉES
// =========================================================

if (!function_exists('e')) {
    function e($v)
    {
        return htmlspecialchars(
            (string)($v ?? ''),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }
}

if (!function_exists('postString')) {
    function postString($k)
    {
        return isset($_POST[$k]) && is_string($_POST[$k])
            ? trim($_POST[$k])
            : '';
    }
}

if (!function_exists('getString')) {
    function getString($k)
    {
        return isset($_GET[$k]) && is_string($_GET[$k])
            ? trim($_GET[$k])
            : '';
    }
}

// =========================================================
// 2. CHAÎNES DE CARACTÈRES
// =========================================================

if (!function_exists('longueur')) {
    function longueur($texte)
    {
        $texte = (string)($texte ?? '');

        return function_exists('mb_strlen')
            ? mb_strlen($texte, 'UTF-8')
            : strlen($texte);
    }
}

if (!function_exists('tronc')) {
    function tronc($texte, $max = 80)
    {
        $texte = (string)($texte ?? '');
        $max = max(0, (int)$max);

        if (longueur($texte) <= $max) {
            return $texte;
        }

        if (function_exists('mb_substr')) {
            return mb_substr($texte, 0, $max, 'UTF-8') . '…';
        }

        return substr($texte, 0, $max) . '…';
    }
}

// =========================================================
// 3. CONVERSIONS NUMÉRIQUES
// =========================================================

if (!function_exists('nombre')) {
    function nombre($valeur)
    {
        return is_numeric($valeur) ? (int)$valeur : 0;
    }
}

if (!function_exists('pourcentage')) {
    function pourcentage($valeur, $total)
    {
        if (
            !is_numeric($valeur)
            || !is_numeric($total)
            || (float)$total <= 0
        ) {
            return '0,0';
        }

        return number_format(
            ((float)$valeur / (float)$total) * 100,
            1,
            ',',
            ''
        );
    }
}

// =========================================================
// 4. DATES
// =========================================================

if (!function_exists('dateFr')) {
    function dateFr($date)
    {
        if (!is_string($date) || trim($date) === '') {
            return '—';
        }

        $ts = strtotime($date);

        return $ts !== false
            ? date('d/m/Y', $ts)
            : '—';
    }
}

if (!function_exists('datetimeFr')) {
    function datetimeFr($date)
    {
        if (!is_string($date) || trim($date) === '') {
            return '—';
        }

        $ts = strtotime($date);

        return $ts !== false
            ? date('d/m/Y à H:i', $ts)
            : '—';
    }
}

if (!function_exists('valideDate')) {
    function valideDate($date, $obligatoire = false)
    {
        if (!is_string($date)) {
            return false;
        }

        if ($date === '') {
            return !$obligatoire;
        }

        $d = DateTime::createFromFormat('!Y-m-d', $date);

        return $d !== false
            && $d->format('Y-m-d') === $date;
    }
}

if (!function_exists('valideDatetime')) {
    function valideDatetime($date, $obligatoire = false)
    {
        if (!is_string($date)) {
            return false;
        }

        if ($date === '') {
            return !$obligatoire;
        }

        $formats = [
            'Y-m-d H:i:s',
            'Y-m-d\TH:i'
        ];

        foreach ($formats as $format) {
            $d = DateTime::createFromFormat($format, $date);

            if ($d !== false && $d->format($format) === $date) {
                return true;
            }
        }

        return false;
    }
}

// =========================================================
// 5. EMAIL
// =========================================================

if (!function_exists('valideEmail')) {
    function valideEmail($email, $maxLongueur = 150)
    {
        if (!is_string($email) || $email === '') {
            return false;
        }

        if (longueur($email) > (int)$maxLongueur) {
            return false;
        }

        return filter_var(
            $email,
            FILTER_VALIDATE_EMAIL
        ) !== false;
    }
}

// =========================================================
// 6. UTILISATEUR
// =========================================================

if (!function_exists('initiales')) {
    function initiales($prenom, $nom)
    {
        $prenom = trim((string)($prenom ?? ''));
        $nom = trim((string)($nom ?? ''));

        if (
            function_exists('mb_substr')
            && function_exists('mb_strtoupper')
        ) {
            return mb_strtoupper(
                mb_substr($prenom, 0, 1, 'UTF-8')
                . mb_substr($nom, 0, 1, 'UTF-8'),
                'UTF-8'
            );
        }

        return strtoupper(
            substr($prenom, 0, 1)
            . substr($nom, 0, 1)
        );
    }
}

if (!function_exists('nomComplet')) {
    function nomComplet($prenom, $nom)
    {
        $prenom = trim((string)($prenom ?? ''));
        $nom = trim((string)($nom ?? ''));

        $resultat = trim($prenom . ' ' . $nom);

        return $resultat !== '' ? $resultat : '—';
    }
}

// =========================================================
// 7. PAGINATION
// =========================================================

if (!function_exists('lienPage')) {
    function lienPage($num, $params = [])
    {
        if (!is_array($params)) {
            $params = [];
        }

        $params['page'] = max(1, (int)$num);

        return '?' . http_build_query($params);
    }
}

// =========================================================
// 8. CSRF
// La session doit être démarrée par auth.php.
// =========================================================

if (!function_exists('csrfGenerer')) {
    function csrfGenerer($cle)
    {
        if (
            session_status() !== PHP_SESSION_ACTIVE
            || !is_string($cle)
            || $cle === ''
        ) {
            return '';
        }

        if (
            empty($_SESSION[$cle])
            || !is_string($_SESSION[$cle])
        ) {
            $_SESSION[$cle] = bin2hex(random_bytes(32));
        }

        return $_SESSION[$cle];
    }
}

if (!function_exists('csrfValider')) {
    function csrfValider($cle, $token)
    {
        if (
            session_status() !== PHP_SESSION_ACTIVE
            || !is_string($cle)
            || $cle === ''
            || !is_string($token)
            || $token === ''
        ) {
            return false;
        }

        if (
            empty($_SESSION[$cle])
            || !is_string($_SESSION[$cle])
        ) {
            return false;
        }

        return hash_equals($_SESSION[$cle], $token);
    }
}

if (!function_exists('csrfRenouveler')) {
    function csrfRenouveler($cle)
    {
        if (
            session_status() !== PHP_SESSION_ACTIVE
            || !is_string($cle)
            || $cle === ''
        ) {
            return '';
        }

        $_SESSION[$cle] = bin2hex(random_bytes(32));

        return $_SESSION[$cle];
    }
}

// =========================================================
// 9. INCIDENTS
// Table : incident
// =========================================================

if (!function_exists('typesIncident')) {
    function typesIncident()
    {
        return [
            'Poste_de_travail',
            'Imprimante',
            'Reseau',
            'Electrique',
            'Securite',
            'Autre'
        ];
    }
}

if (!function_exists('libelleTypeIncident')) {
    function libelleTypeIncident($type)
    {
        return match ($type) {
            'Poste_de_travail' => 'Poste de travail',
            'Imprimante'       => 'Imprimante',
            'Reseau'           => 'Réseau',
            'Electrique'       => 'Électrique',
            'Securite'         => 'Sécurité',
            'Autre'            => 'Autre',
            default            => (string)$type,
        };
    }
}

if (!function_exists('couleurTypeIncident')) {
    function couleurTypeIncident($type)
    {
        return match ($type) {
            'Poste_de_travail' => 'primary',
            'Imprimante'       => 'info',
            'Reseau'           => 'warning',
            'Electrique'       => 'danger',
            'Securite'         => 'dark',
            'Autre'            => 'secondary',
            default            => 'secondary',
        };
    }
}

if (!function_exists('prioritesIncident')) {
    function prioritesIncident()
    {
        return ['Basse', 'Moyenne', 'Haute', 'Critique'];
    }
}

if (!function_exists('statutsIncident')) {
    function statutsIncident()
    {
        return ['Signale', 'En_cours', 'Resolu', 'Cloture'];
    }
}

if (!function_exists('couleurStatutIncident')) {
    function couleurStatutIncident($statut)
    {
        return match ($statut) {
            'Signale'  => 'info',
            'En_cours' => 'warning',
            'Resolu'   => 'success',
            'Cloture'  => 'secondary',
            default    => 'secondary',
        };
    }
}

if (!function_exists('libelleStatutIncident')) {
    function libelleStatutIncident($statut)
    {
        return match ($statut) {
            'Signale'  => 'Signalé',
            'En_cours' => 'En cours',
            'Resolu'   => 'Résolu',
            'Cloture'  => 'Clôturé',
            default    => (string)$statut,
        };
    }
}

// =========================================================
// 10. PRIORITÉS COMMUNES
// Tables : incident, intervention
// =========================================================

if (!function_exists('priorites')) {
    function priorites()
    {
        return ['Basse', 'Moyenne', 'Haute', 'Critique'];
    }
}

if (!function_exists('couleurPriorite')) {
    function couleurPriorite($priorite)
    {
        return match ($priorite) {
            'Critique' => 'danger',
            'Haute'    => 'warning',
            'Moyenne'  => 'info',
            'Basse'    => 'success',
            default    => 'secondary',
        };
    }
}

if (!function_exists('libellePriorite')) {
    function libellePriorite($priorite)
    {
        return match ($priorite) {
            'Critique' => 'Critique',
            'Haute'    => 'Haute',
            'Moyenne'  => 'Moyenne',
            'Basse'    => 'Basse',
            default    => (string)$priorite,
        };
    }
}

// =========================================================
// 11. INTERVENTIONS
// Table : intervention
// =========================================================

if (!function_exists('typesIntervention')) {
    function typesIntervention()
    {
        return ['Corrective', 'Preventive'];
    }
}

if (!function_exists('libelleTypeIntervention')) {
    function libelleTypeIntervention($type)
    {
        return match ($type) {
            'Corrective' => 'Corrective',
            'Preventive' => 'Préventive',
            default      => (string)$type,
        };
    }
}

if (!function_exists('couleurTypeIntervention')) {
    function couleurTypeIntervention($type)
    {
        return match ($type) {
            'Corrective' => 'warning',
            'Preventive' => 'info',
            default      => 'secondary',
        };
    }
}

if (!function_exists('statutsIntervention')) {
    function statutsIntervention()
    {
        return ['En_cours', 'Termine', 'Planifie'];
    }
}

if (!function_exists('couleurStatutIntervention')) {
    function couleurStatutIntervention($statut)
    {
        return match ($statut) {
            'En_cours' => 'warning',
            'Termine'  => 'success',
            'Planifie' => 'primary',
            default    => 'secondary',
        };
    }
}

if (!function_exists('libelleStatutIntervention')) {
    function libelleStatutIntervention($statut)
    {
        return match ($statut) {
            'En_cours' => 'En cours',
            'Termine'  => 'Terminé',
            'Planifie' => 'Planifié',
            default    => (string)$statut,
        };
    }
}

// =========================================================
// 12. COMPOSANTS
// Table : composant
// =========================================================

if (!function_exists('typesComposant')) {
    function typesComposant()
    {
        return [
            'RAM',
            'Disque_dur',
            'Alimentation',
            'Carte_son',
            'Pile_BIOS',
            'Carte_graphique'
        ];
    }
}

if (!function_exists('libelleTypeComposant')) {
    function libelleTypeComposant($type)
    {
        return match ($type) {
            'RAM'             => 'Mémoire RAM',
            'Disque_dur'      => 'Disque dur',
            'Alimentation'    => 'Alimentation',
            'Carte_son'       => 'Carte son',
            'Pile_BIOS'       => 'Pile BIOS',
            'Carte_graphique' => 'Carte graphique',
            default           => (string)$type,
        };
    }
}

if (!function_exists('etatsComposant')) {
    function etatsComposant()
    {
        return ['Fonctionnel', 'Defectueux', 'Absent'];
    }
}

if (!function_exists('libelleEtatComposant')) {
    function libelleEtatComposant($etat)
    {
        return match ($etat) {
            'Fonctionnel' => 'Fonctionnel',
            'Defectueux'  => 'Défectueux',
            'Absent'      => 'Absent',
            default       => (string)$etat,
        };
    }
}

if (!function_exists('couleurEtatComposant')) {
    function couleurEtatComposant($etat)
    {
        return match ($etat) {
            'Fonctionnel' => 'success',
            'Defectueux'  => 'danger',
            'Absent'      => 'secondary',
            default       => 'secondary',
        };
    }
}

// =========================================================
// 13. MATÉRIELS
// Table : materiel
// =========================================================

if (!function_exists('etatsMateriel')) {
    function etatsMateriel()
    {
        return ['Fonctionnel', 'A_reparer', 'Hors_service'];
    }
}

if (!function_exists('couleurEtatMateriel')) {
    function couleurEtatMateriel($etat)
    {
        return match ($etat) {
            'Fonctionnel'  => 'success',
            'A_reparer'    => 'warning',
            'Hors_service' => 'danger',
            default        => 'secondary',
        };
    }
}

if (!function_exists('libelleEtatMateriel')) {
    function libelleEtatMateriel($etat)
    {
        return match ($etat) {
            'Fonctionnel'  => 'Fonctionnel',
            'A_reparer'    => 'À réparer',
            'Hors_service' => 'Hors service',
            default        => (string)$etat,
        };
    }
}

// =========================================================
// 14. MOUVEMENTS DE CONSOMMABLES
// Table : mouvement_consommable
// =========================================================

if (!function_exists('typesMouvement')) {
    function typesMouvement()
    {
        return ['Entree', 'Sortie'];
    }
}

if (!function_exists('libelleTypeMouvement')) {
    function libelleTypeMouvement($type)
    {
        return match ($type) {
            'Entree' => 'Entrée',
            'Sortie' => 'Sortie',
            default  => (string)$type,
        };
    }
}

if (!function_exists('couleurMouvement')) {
    function couleurMouvement($type)
    {
        return match ($type) {
            'Entree' => 'success',
            'Sortie' => 'danger',
            default  => 'secondary',
        };
    }
}

// =========================================================
// 15. PLANNING DE MAINTENANCE
// Table : planning_maintenance
// =========================================================

if (!function_exists('frequencesMaintenance')) {
    function frequencesMaintenance()
    {
        return ['Mensuelle', 'Trimestrielle', 'Annuelle'];
    }
}

if (!function_exists('libelleFrequenceMaintenance')) {
    function libelleFrequenceMaintenance($frequence)
    {
        return match ($frequence) {
            'Mensuelle'    => 'Mensuelle',
            'Trimestrielle'=> 'Trimestrielle',
            'Annuelle'     => 'Annuelle',
            default        => (string)$frequence,
        };
    }
}

if (!function_exists('statutsPlanning')) {
    function statutsPlanning()
    {
        return ['Planifie', 'En_cours', 'Termine', 'Suspendu'];
    }
}

if (!function_exists('couleurStatutPlanning')) {
    function couleurStatutPlanning($statut)
    {
        return match ($statut) {
            'Planifie' => 'primary',
            'En_cours' => 'warning',
            'Termine'  => 'success',
            'Suspendu' => 'secondary',
            default    => 'secondary',
        };
    }
}

if (!function_exists('libelleStatutPlanning')) {
    function libelleStatutPlanning($statut)
    {
        return match ($statut) {
            'Planifie' => 'Planifié',
            'En_cours' => 'En cours',
            'Termine'  => 'Terminé',
            'Suspendu' => 'Suspendu',
            default    => (string)$statut,
        };
    }
}

// =========================================================
// 16. RÔLES UTILISATEURS
// Table : utilisateur
// =========================================================

if (!function_exists('rolesUtilisateur')) {
    function rolesUtilisateur()
    {
        return ['Admin', 'Technicien', 'Agent'];
    }
}

if (!function_exists('couleurRole')) {
    function couleurRole($role)
    {
        return match ($role) {
            'Admin'      => 'danger',
            'Technicien' => 'primary',
            'Agent'      => 'success',
            default      => 'secondary',
        };
    }
}

if (!function_exists('libelleRole')) {
    function libelleRole($role)
    {
        return match ($role) {
            'Admin'      => 'Administrateur',
            'Technicien' => 'Technicien',
            'Agent'      => 'Agent',
            default      => (string)$role,
        };
    }
}

// =========================================================
// 17. DROITS UTILISATEUR
// Les clés de session doivent correspondre à auth.php.
// =========================================================

if (!function_exists('roleUtilisateur')) {
    function roleUtilisateur()
    {
        return (string)($_SESSION['user_role'] ?? '');
    }
}

if (!function_exists('estAdmin')) {
    function estAdmin()
    {
        return roleUtilisateur() === 'Admin';
    }
}

if (!function_exists('estTechnicien')) {
    function estTechnicien()
    {
        return roleUtilisateur() === 'Technicien';
    }
}

if (!function_exists('peutGerer')) {
    function peutGerer()
    {
        return in_array(
            roleUtilisateur(),
            ['Admin', 'Technicien'],
            true
        );
    }
}

if (!function_exists('idUtilisateurConnecte')) {
    function idUtilisateurConnecte()
    {
        return max(0, (int)($_SESSION['user_id'] ?? 0));
    }
}

// =========================================================
// 18. MESSAGES FLASH
// =========================================================

if (!function_exists('flashMessage')) {
    function flashMessage($code)
    {
        return match ($code) {
            'ajoute'   => 'Enregistrement effectué avec succès.',
            'modifie'  => 'Modification enregistrée avec succès.',
            'supprime' => 'Suppression effectuée avec succès.',
            'erreur'   => 'Une erreur est survenue.',
            default    => '',
        };
    }
}
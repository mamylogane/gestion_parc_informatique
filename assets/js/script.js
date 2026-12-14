
/**
 * =========================================================
 * SCRIPTS GLOBAUX - DSIC Gestion de Parc Informatique
 * Fichier : assets/js/script.js
 * Compatible Bootstrap 5.3.9
 * =========================================================
 */

document.addEventListener('DOMContentLoaded', function () {

    'use strict';

    /* =====================================================
       1. INITIALISATION DE BOOTSTRAP
       ===================================================== */

    if (typeof bootstrap !== 'undefined') {

        // Tooltips
        document.querySelectorAll('[data-bs-toggle="tooltip"]')
            .forEach(function (element) {
                bootstrap.Tooltip.getOrCreateInstance(element);
            });

        // Popovers
        document.querySelectorAll('[data-bs-toggle="popover"]')
            .forEach(function (element) {
                bootstrap.Popover.getOrCreateInstance(element);
            });
    }


    /* =====================================================
       2. FERMETURE AUTOMATIQUE DES ALERTES
       Uniquement les messages de succès
       ===================================================== */

    document.querySelectorAll('.alert-success.alert-dismissible')
        .forEach(function (alert) {

            window.setTimeout(function () {

                if (!alert.isConnected) {
                    return;
                }

                if (typeof bootstrap !== 'undefined') {
                    bootstrap.Alert.getOrCreateInstance(alert).close();
                } else {
                    alert.remove();
                }

            }, 5000);
        });


    /* =====================================================
       3. CONFIRMATION DES ACTIONS SENSIBLES
       Utilisation : data-confirm="Message"
       ===================================================== */

    document.querySelectorAll('[data-confirm]')
        .forEach(function (element) {

            element.addEventListener('click', function (event) {

                const message = element.getAttribute('data-confirm');

                if (message && !window.confirm(message)) {
                    event.preventDefault();
                    event.stopPropagation();
                }

            });
        });


    /* =====================================================
       4. PROTECTION CONTRE LES DOUBLES SOUMISSIONS
       ===================================================== */

    document.querySelectorAll('form[data-prevent-double-submit]')
        .forEach(function (form) {

            form.addEventListener('submit', function (event) {

                if (form.dataset.submitting === 'true') {
                    event.preventDefault();
                    return;
                }

                // Laisser les autres gestionnaires de validation
                // terminer avant de désactiver les boutons.
                window.setTimeout(function () {

                    if (event.defaultPrevented) {
                        return;
                    }

                    form.dataset.submitting = 'true';

                    form.querySelectorAll(
                        'button[type="submit"], input[type="submit"]'
                    ).forEach(function (button) {

                        if (button.disabled) {
                            return;
                        }

                        button.dataset.originalHtml =
                            button.tagName === 'BUTTON'
                                ? button.innerHTML
                                : button.value;

                        button.disabled = true;

                        if (button.tagName === 'BUTTON') {
                            button.innerHTML =
                                '<span class="spinner-border spinner-border-sm me-1" ' +
                                'aria-hidden="true"></span>Envoi...';
                        } else {
                            button.value = 'Envoi...';
                        }

                    });

                }, 0);

            });

        });


    /* =====================================================
       5. FILTRAGE DES MATÉRIELS PAR SERVICE
       Utilisation :
       - select #id_service
       - select #id_materiel
       - option avec data-service="ID"
       ===================================================== */

    const serviceSelect = document.getElementById('id_service');
    const materielSelect = document.getElementById('id_materiel');

    if (serviceSelect && materielSelect) {

        function filtrerMateriels() {

            const serviceId = serviceSelect.value;
            const options = Array.from(materielSelect.options);

            let selectionConservee = false;

            options.forEach(function (option, index) {

                // La première option est généralement
                // l'option de sélection par défaut.
                if (index === 0 || option.value === '') {
                    option.hidden = false;
                    return;
                }

                const optionService = option.dataset.service;

                const correspond =
                    serviceId === '' ||
                    optionService === serviceId;

                option.hidden = !correspond;

                if (option.selected && correspond) {
                    selectionConservee = true;
                }

            });

            // Réinitialiser le matériel si celui-ci
            // ne correspond plus au service sélectionné.
            if (!selectionConservee && materielSelect.value !== '') {
                materielSelect.value = '';
            }

        }

        serviceSelect.addEventListener('change', filtrerMateriels);

        // Appliquer le filtre dès le chargement.
        filtrerMateriels();
    }


    /* =====================================================
       6. AFFICHAGE DES FICHIERS SÉLECTIONNÉS
       Utilisation :
       data-file-label="#nom_fichier"
       ===================================================== */

    document.querySelectorAll(
        'input[type="file"][data-file-label]'
    ).forEach(function (input) {

        input.addEventListener('change', function () {

            const label = document.querySelector(
                input.dataset.fileLabel
            );

            if (!label) {
                return;
            }

            if (input.files && input.files.length > 0) {

                label.textContent = Array.from(input.files)
                    .map(function (file) {
                        return file.name;
                    })
                    .join(', ');

            } else {

                label.textContent = 'Aucun fichier sélectionné';

            }

        });

    });


    /* =====================================================
       7. GESTION DES LIENS VIDES
       ===================================================== */

    document.querySelectorAll('a[href="#"]')
        .forEach(function (link) {

            link.addEventListener('click', function (event) {
                event.preventDefault();
            });

        });


    /* =====================================================
       8. MESSAGE DE CHARGEMENT
       ===================================================== */

    console.info(
        'DSIC : JavaScript global chargé avec succès.'
    );

});
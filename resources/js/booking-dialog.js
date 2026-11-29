// Modale de réservation : une seule <dialog> pour tous les cours.
// Chaque bouton "Réserver" porte les infos de son cours en data-* ; on les recopie dans la modale.

const dialog = document.querySelector('[data-booking-dialog]');

if (dialog) {
    const form = dialog.querySelector('[data-booking-form]');
    // Petit raccourci : trouve un élément de la modale par son attribut data-booking-xxx
    const part = (name) => dialog.querySelector(`[data-booking-${name}]`);

    // ---------- Invités (personnes ajoutées, sans compte) ----------
    // Seulement sur des places libres : maxGuests = places libres - 1 (une place est pour la personne qui réserve)
    let maxGuests = 0;
    let isFull = false;
    const guestList = part('guest-list');

    const guestRows = () => guestList.querySelectorAll('.booking-guest');

    // Après chaque ajout / retrait : lien « Ajouter » visible ou non, phrase d'aide, texte du bouton
    const updateGuests = () => {
        const count = guestRows().length;
        const remaining = maxGuests - count;
        const plural = (n) => (n > 1 ? 's' : '');

        part('add-guest').hidden = remaining <= 0;

        if (count === 0) {
            part('guests-hint').textContent = `Vous venez avec quelqu'un ? Vous pouvez ajouter jusqu'à ${maxGuests} personne${plural(maxGuests)}, sans compte.`;
        } else if (remaining >= 0) {
            part('guests-hint').textContent = remaining > 0
                ? `Encore ${remaining} place${plural(remaining)} libre${plural(remaining)}.`
                : 'Votre groupe occupe toutes les places libres.';
        } else {
            // Après un refus : des places ont été prises entre-temps
            part('guests-hint').textContent = `Il n'y a plus assez de places : retirez ${-remaining} personne${plural(-remaining)}.`;
        }

        part('submit').textContent = isFull
            ? "Rejoindre la liste d'attente"
            : count > 0 ? `Confirmer ${count + 1} places` : 'Confirmer la réservation';
    };

    // Renumérote les lignes 0, 1, 2... : le serveur refuse les trous (règle "list" de BookingRequest).
    // id / for relient chaque libellé à son champ (clic sur « Prénom », lecteurs d'écran)
    const renumberGuests = () => {
        guestRows().forEach((row, index) => {
            row.querySelector('legend').textContent = `Personne ${index + 2}`; // la n°1, c'est le titulaire
            row.querySelectorAll('input[data-field]').forEach((input) => {
                input.id = `guest-${index}-${input.dataset.field}`;
                input.name = `booking[guests][${index}][${input.dataset.field}]`;
            });
            row.querySelectorAll('label[data-field]').forEach((label) => {
                label.htmlFor = `guest-${index}-${label.dataset.field}`; // htmlFor : l'attribut "for" en JS
            });
        });
        updateGuests();
    };

    const addGuest = (values = {}, focus = true) => {
        // template.content : le contenu du <template> ; cloneNode(true) : copie complète, enfants compris
        const row = part('guest-template').content.firstElementChild.cloneNode(true);
        row.querySelectorAll('input[data-field]').forEach((input) => {
            input.value = values[input.dataset.field] ?? '';
        });
        row.querySelector('[data-booking-remove-guest]').addEventListener('click', () => {
            row.remove();
            renumberGuests();
            part('add-guest').focus(); // le bouton cliqué a disparu : on place le focus sur un élément proche
        });

        guestList.append(row);
        renumberGuests();
        if (focus) {
            row.querySelector('input').focus();
        }
    };

    if (form) {
        part('add-guest').addEventListener('click', () => addGuest());
    }

    const fill = (button) => {
        // dataset : accès aux attributs data-* (data-course-id → dataset.courseId)
        const { courseId, action, title, when, location, description, full, placesLeft } = button.dataset;
        isFull = full === '1';

        // Le formulaire n'existe que pour un compte confirmé (visiteur : boutons de connexion à la place)
        if (form) {
            form.action = action; // le formulaire sera envoyé à /cours/{id}/reservations
            part('course-id').value = courseId;

            // Nouveau cours choisi : on repart sans invité
            maxGuests = isFull ? 0 : Number(placesLeft) - 1;
            guestList.replaceChildren(); // replaceChildren() sans argument : vide l'élément
            part('guests').hidden = maxGuests < 1; // complet ou dernière place : pas d'invité possible
            updateGuests();
        }

        // textContent : insère du texte brut, jamais interprété comme du HTML (protection XSS)
        part('title').textContent = title;
        part('when').textContent = when;
        part('location').textContent = location;
        part('description').textContent = description;
        part('description').hidden = !description; // pas de description → paragraphe masqué

        part('heading').textContent = isFull ? "Liste d'attente" : 'Réserver';
        part('full-notice').hidden = !isFull;
    };

    // Nouvelle ouverture par un clic : on retire les erreurs d'une tentative précédente
    const clearErrors = () => {
        dialog.querySelectorAll('.form-error, .form-alert-error').forEach((el) => el.remove());
        dialog.querySelectorAll('.has-error').forEach((el) => el.classList.remove('has-error'));
    };

    const open = (button, keepErrors = false) => {
        if (!keepErrors) {
            clearErrors();
        }
        fill(button);
        dialog.showModal(); // ouverture "modale" : fond assombri, Échap pour fermer, page derrière inerte
    };

    document.querySelectorAll('[data-booking-open]').forEach((button) => {
        button.addEventListener('click', () => open(button));
    });

    // Clic sur le fond assombri : la cible du clic est la <dialog> elle-même (le contenu est dans .booking-dialog-inner)
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });

    // Après une erreur, Blade a mis l'id du cours dans data-reopen-course : on rouvre sur ce cours
    const reopenId = dialog.dataset.reopenCourse;
    if (reopenId) {
        const button = document.querySelector(`[data-booking-open][data-course-id="${reopenId}"]`);
        if (button) {
            open(button, true);

            // Invités tapés avant le refus : on recrée leurs lignes pour ne pas tout retaper
            // (seulement si le cours accepte encore des invités ; sinon le message d'erreur explique pourquoi)
            if (form && maxGuests >= 1) {
                const oldGuests = JSON.parse(dialog.dataset.oldGuests || '[]');
                // Array.isArray : old() renvoie ce qui a été envoyé, pas forcément une liste
                (Array.isArray(oldGuests) ? oldGuests : []).forEach((guest) => addGuest(guest, false));
            }
        } else {
            // Le cours n'est plus dans l'agenda (il a commencé entre-temps) : on affiche l'erreur
            // au-dessus de l'agenda plutôt que dans une modale qu'on ne peut pas rouvrir
            const alert = dialog.querySelector('.form-alert-error');
            if (alert) {
                document.querySelector('.course-carousel').before(alert); // before() : déplace l'élément juste avant
            }
        }
    }
}

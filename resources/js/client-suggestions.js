// Inscription par le coach (page « Inscrits ») : en tapant un prénom, le navigateur propose les comptes clients
// (<datalist id="client-suggestions">). Quand le coach en choisit un, le champ Prénom contient tout le texte
// de la suggestion (« Alice Dupont — alice@mail.be ») : on le remplace par le prénom seul et on remplit
// Nom et Email. Si le texte tapé ne correspond à aucune suggestion, on ne touche à rien (saisie à la main).

const input = document.querySelector('[data-client-suggest]');

if (input) {
    const form = input.form; // .form : le <form> qui contient le champ
    // input.list : la <datalist> reliée par l'attribut list="…"
    const options = Array.from(input.list?.options ?? []);

    // Événement 'input' : déclenché à chaque frappe, et aussi quand on choisit une suggestion
    input.addEventListener('input', () => {
        const chosen = options.find((option) => option.value === input.value);

        if (! chosen) {
            return;
        }

        // dataset.firstName : lit l'attribut data-first-name (les tirets deviennent des majuscules)
        input.value = chosen.dataset.firstName;
        form.elements.last_name.value = chosen.dataset.lastName;
        form.elements.email.value = chosen.dataset.email;
    });
}

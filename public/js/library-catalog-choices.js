(() => {
    document.querySelectorAll('[data-catalog-choice]').forEach(wrapper => {
        const select = wrapper.querySelector('select');
        const panel = wrapper.querySelector('[data-new-choice]');
        const input = panel.querySelector('input');
        const addOption = select.querySelector('[data-add-choice]');
        let previous = select.value;
        function close() {
            panel.hidden = true;
            input.disabled = true;
            input.required = false;
            input.value = '';
            select.setCustomValidity('');
        }
        function add() {
            const value = input.value.trim();
            if (!value) { input.reportValidity(); return; }
            let option = Array.from(select.options).find(o => !o.hasAttribute('data-add-choice') && o.value && o.value.toLocaleLowerCase('nl') === value.toLocaleLowerCase('nl'));
            if (!option) { option = new Option(value, value); select.add(option, addOption); }
            select.value = option.value;
            previous = option.value;
            close();
            select.focus();
        }
        select.addEventListener('change', () => {
            if (select.options[select.selectedIndex] === addOption) {
                panel.hidden = false;
                input.disabled = false;
                input.required = true;
                select.setCustomValidity('Voeg de nieuwe keuze toe of annuleer.');
                input.focus();
            } else { previous = select.value; close(); }
        });
        panel.querySelector('[data-confirm-choice]').addEventListener('click', add);
        panel.querySelector('[data-cancel-choice]').addEventListener('click', () => {
            select.value = previous;
            close();
            select.focus();
        });
        input.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); add(); } });
    });
})();

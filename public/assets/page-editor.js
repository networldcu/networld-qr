'use strict';

for (const group of document.querySelectorAll('[data-rows]')) {
    const list = group.querySelector('[data-row-list]');
    const template = group.querySelector('[data-row-template]');
    const add = group.querySelector('[data-add-row]');
    const maximum = Number(group.dataset.limit);
    let nextIndex = list.children.length;

    const updateLimit = () => { add.disabled = list.children.length >= maximum; };
    add.addEventListener('click', () => {
        if (list.children.length >= maximum) return;
        const fragment = template.content.cloneNode(true);
        for (const field of fragment.querySelectorAll('[name]')) {
            field.name = field.name.replace('__INDEX__', String(nextIndex));
        }
        const firstField = fragment.querySelector('input');
        nextIndex += 1;
        list.append(fragment);
        updateLimit();
        firstField.focus();
    });
    list.addEventListener('click', event => {
        const remove = event.target.closest('[data-remove-row]');
        if (!remove) return;
        remove.closest('[data-row]').remove();
        updateLimit();
        add.focus();
    });
    updateLimit();
}

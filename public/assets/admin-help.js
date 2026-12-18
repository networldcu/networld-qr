'use strict';

let current = null;
let pinned = false;
function closeHelp() {
    if (!current) return;
    current.querySelector('[role="tooltip"]').hidden = true;
    current = null;
    pinned = false;
}
function openHelp(container) {
    if (current !== container) closeHelp();
    current = container;
    const button = container.querySelector('button');
    const tooltip = container.querySelector('[role="tooltip"]');
    tooltip.hidden = false;
    const box = button.getBoundingClientRect();
    const left = Math.max(8, Math.min(box.left, document.documentElement.clientWidth - tooltip.offsetWidth - 8));
    const top = box.bottom + tooltip.offsetHeight + 8 <= window.innerHeight
        ? box.bottom + 6
        : Math.max(8, box.top - tooltip.offsetHeight - 6);
    tooltip.style.left = left + 'px';
    tooltip.style.top = top + 'px';
}
document.querySelectorAll('.admin-help').forEach(container => {
    const button = container.querySelector('button');
    button.addEventListener('pointerenter', event => { if (event.pointerType === 'mouse' && !pinned) openHelp(container); });
    button.addEventListener('pointerleave', () => { if (!pinned && current === container && button !== document.activeElement) closeHelp(); });
    button.addEventListener('focus', () => openHelp(container));
    button.addEventListener('blur', () => { if (current === container) closeHelp(); });
    button.addEventListener('click', () => {
        if (current === container && pinned) {
            closeHelp();
        } else {
            openHelp(container);
            pinned = true;
        }
    });
});
document.addEventListener('pointerdown', event => { if (current && !current.contains(event.target)) closeHelp(); });
document.addEventListener('keydown', event => { if (event.key === 'Escape' && current) { closeHelp(); event.preventDefault(); } }, {capture:true});
window.addEventListener('resize', () => { if (current) openHelp(current); });
window.addEventListener('scroll', () => { if (current) openHelp(current); }, true);

'use strict';
// Підтвердження перед небезпечною дією. УВАГА: це лише зручність для користувача,
// реальний захист — POST + CSRF-токен на сервері (confirm() легко обійти).
document.querySelectorAll('form[data-confirm]').forEach(form => {
    form.addEventListener('submit', event => {
        if (!confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
});

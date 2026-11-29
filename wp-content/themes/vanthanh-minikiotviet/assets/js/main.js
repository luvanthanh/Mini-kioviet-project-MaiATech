document.addEventListener('DOMContentLoaded', () => {
  const menu = document.querySelector('.menu-toggle');
  const nav = document.getElementById('primary-nav');
  menu?.addEventListener('click', () => {
    const open = menu.getAttribute('aria-expanded') !== 'true';
    menu.setAttribute('aria-expanded', String(open));
    nav.classList.toggle('is-open', open);
  });
  document.querySelectorAll('[data-quantity]').forEach(button => {
    button.addEventListener('click', () => {
      const input = button.parentElement.querySelector('input');
      const value = Math.max(Number(input.min) || 1, Math.min(Number(input.max) || 999, (Number(input.value) || 1) + Number(button.dataset.quantity)));
      input.value = String(value);
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });
  });
  document.querySelectorAll('form').forEach(form => {
    if (form.method.toLowerCase() !== 'post') return;
    form.addEventListener('submit', () => setTimeout(() => {
      form.querySelectorAll('button[type="submit"],button:not([type])').forEach(button => { button.disabled = true; });
      document.querySelectorAll('button[form="' + form.id + '"]').forEach(button => { button.disabled = true; button.textContent = 'Đang gửi đơn…'; });
    }, 0));
  });
});

document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('checkout-form');
  const fields = ['name', 'phone', 'email', 'address', 'note'];
  // Keep an unfinished form only for this browser tab; never put contact data in URLs.
  const key = 'vt-checkout:' + location.pathname;
  if (form) {
    try {
      const saved = JSON.parse(sessionStorage.getItem(key) || '{}');
      fields.forEach(name => { if (typeof saved[name] === 'string') form.elements[name].value = saved[name]; });
      form.addEventListener('input', () => {
        const values = Object.fromEntries(fields.map(name => [name, form.elements[name].value]));
        sessionStorage.setItem(key, JSON.stringify(values));
      });
    } catch (_) { /* Checkout remains usable when browser storage is unavailable. */ }
  }
  if (document.querySelector('.receipt-card')) {
    try { Object.keys(sessionStorage).filter(name => name.startsWith('vt-checkout:')).forEach(name => sessionStorage.removeItem(name)); } catch (_) {}
  }
});

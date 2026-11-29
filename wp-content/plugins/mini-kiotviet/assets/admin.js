document.addEventListener('DOMContentLoaded', function () {
  const lines = document.getElementById('mkv-order-lines');
  document.getElementById('mkv-add-line')?.addEventListener('click', function () {
    if (lines.children.length >= 100) return;
    const row = lines.firstElementChild.cloneNode(true);
    row.querySelector('select').value = '';
    row.querySelector('input').value = '1';
    lines.append(row);
  });
  lines?.addEventListener('click', function (event) {
    if (event.target.closest('.mkv-remove-line') && lines.children.length > 1) event.target.closest('.mkv-order-line').remove();
  });
  const type = document.getElementById('mkv-type');
  const target = document.getElementById('mkv-target');
  function updateTransfer() {
    if (!target || !type) return;
    target.disabled = type.value !== 'transfer';
    target.required = type.value === 'transfer';
    if (target.disabled) target.value = '0';
  }
  type?.addEventListener('change', updateTransfer);
  updateTransfer();
  document.querySelectorAll('.mkv-admin form[method="post"], .mkv-inventory form, .mkv-customers form[method="post"]').forEach(form => {
    form.addEventListener('submit', function () {
      setTimeout(() => form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(button => { button.disabled = true; }), 0);
    });
  });
  document.getElementById('mkv-pick-logo')?.addEventListener('click', function () {
    if (!window.wp?.media) return;
    const frame = wp.media({title: 'Chọn logo', button: {text: 'Dùng logo này'}, library: {type: 'image'}, multiple: false});
    frame.on('select', function () {
      const file = frame.state().get('selection').first().toJSON();
      document.getElementById('mkv-store-logo').value = file.url;
      const preview = document.getElementById('mkv-logo-preview');
      preview.src = file.url;
      preview.style.display = 'block';
    });
    frame.open();
  });
});

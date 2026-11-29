(function () {
  const canvas = document.getElementById('mkv-report-chart');
  if (!canvas || !window.mkvReport) return;
  if (typeof Chart === 'undefined') {
    document.getElementById('mkv-report-error').textContent = 'Không tải được Chart.js. Kiểm tra kết nối Internet.';
    return;
  }
  const money = value => new Intl.NumberFormat('vi-VN', {style: 'currency', currency: mkvReport.currency}).format(value);
  new Chart(canvas, {
    type: 'line',
    data: {labels: mkvReport.points.map(row => row.label), datasets: [{label: 'Doanh thu (' + mkvReport.currency + ')', data: mkvReport.points.map(row => row.revenue), borderColor: '#3858f6', backgroundColor: '#3858f61a', fill: true, tension: 0.25}]},
    options: {responsive: true, maintainAspectRatio: false, scales: {y: {beginAtZero: true}}, plugins: {tooltip: {callbacks: {label: context => money(context.parsed.y)}}}}
  });
})();

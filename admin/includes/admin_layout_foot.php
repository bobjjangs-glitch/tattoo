<script src="/tattoo/assets/js/app.js" defer></script>
<script>
// 좁은 화면에서 표를 카드로 펼칠 때 쓸 항목 이름을 칸마다 붙인다.
document.querySelectorAll('.data-table').forEach(table => {
  const labels = [...table.querySelectorAll('thead th')].map(th => th.textContent.trim());
  table.querySelectorAll('tbody tr').forEach(row => {
    if (row.cells.length === labels.length) [...row.cells].forEach((cell, i) => cell.dataset.label = labels[i]);
  });
});
</script>
</body>
</html>

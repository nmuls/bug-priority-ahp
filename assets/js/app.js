// Konfirmasi sebelum aksi hapus / proses yang mengubah data.
document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
        if (!confirm(form.dataset.confirm)) {
            ev.preventDefault();
        }
    });
});

// Form perbandingan berpasangan: tampilkan arti pilihan di sebelah slider.
document.querySelectorAll('.pair').forEach(function (row) {
    var input = row.querySelector('input[type=range]');
    var out = row.querySelector('.pair-text');
    if (!input || !out) return;
    var a = row.dataset.a, b = row.dataset.b;
    var labels = JSON.parse(row.closest('form').dataset.labels);
    function update() {
        // slider -8..8 (kiri = A, kanan = B) dipetakan ke nilai tersimpan:
        // 0 -> 1, k<0 -> A lebih penting (|k|+1), k>0 -> B lebih penting (-(k+1))
        var k = parseInt(input.value, 10);
        var hidden = row.querySelector('input[type=hidden]');
        var v = k === 0 ? 1 : (k < 0 ? -k + 1 : -(k + 1));
        hidden.value = v;
        var n = Math.abs(v);
        out.textContent = v === 1
            ? a + ' dan ' + b + ' sama penting (1)'
            : (v > 0 ? a : b) + ' ' + labels[n].toLowerCase() + ' daripada ' + (v > 0 ? b : a) + ' (' + n + ')';
        row.classList.toggle('lean-a', v > 1);
        row.classList.toggle('lean-b', v < 0);
    }
    input.addEventListener('input', update);
    update();
});

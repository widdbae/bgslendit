document.addEventListener('DOMContentLoaded', () => {
    // 1. Live Filter Tabel Offline (untuk Master Data & Riwayat)
    const tableSearchInputs = document.querySelectorAll('[data-table-filter]');
    tableSearchInputs.forEach(input => {
        const targetId = input.getAttribute('data-table-filter');
        const table = document.getElementById(targetId);
        if (!table) return;

        input.addEventListener('keyup', () => {
            const keyword = input.value.toLowerCase().trim();
            const rows = table.querySelectorAll('tbody tr');
            rows.forEach(row => {
                if (row.classList.contains('empty-row')) return;
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(keyword) ? '' : 'none';
            });
        });
    });

    // 2. Toggle Jatuh Tempo pada Form Peminjaman
    const radioJenis = document.querySelectorAll('input[name="jenis_pinjam"]');
    const wrapperTempo = document.getElementById('wrapper_jatuh_tempo');
    const inputTempo = document.getElementById('tanggal_jatuh_tempo');

    if (radioJenis.length && wrapperTempo && inputTempo) {
        const updateTempoState = () => {
            const selected = document.querySelector('input[name="jenis_pinjam"]:checked');
            if (selected && selected.value === 'Tempo') {
                wrapperTempo.classList.remove('d-none');
                inputTempo.required = true;
            } else {
                wrapperTempo.classList.add('d-none');
                inputTempo.required = false;
                inputTempo.value = '';
            }
        };
        radioJenis.forEach(r => r.addEventListener('change', updateTempoState));
        updateTempoState();
    }
});

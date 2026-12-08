{{--
    Penghitung progres form inspeksi klasik.
    - [data-inspection-item]  : kartu item (berisi radio kondisi)
    - [data-inspection-progress], [data-count-for] : ringkasan di action bar
    - data-require-all pada form  : semua item wajib dinilai sebelum submit
    - data-confirm pada form      : pesan konfirmasi sebelum submit
--}}
<script>
    (() => {
        document.querySelectorAll('[data-inspection-form]').forEach((form) => {
            const items = Array.from(document.querySelectorAll('[data-inspection-item]'));
            const progress = document.querySelector('[data-inspection-progress]');
            const badges = Array.from(document.querySelectorAll('[data-count-for]'));
            const radioSelector = 'input[type="radio"][name$="[condition]"]';

            const valueOf = (item) => item.querySelector(radioSelector + ':checked')?.value ?? null;

            function refresh() {
                const counts = {};
                let rated = 0;

                items.forEach((item) => {
                    const value = valueOf(item);

                    // Tandai kartu yang memiliki temuan.
                    item.classList.toggle('ui-flag', value === 'rusak' || value === 'lecet' || value === 'tidak_ada');
                    item.classList.toggle('ui-tone-danger', value === 'rusak' || value === 'tidak_ada');
                    item.classList.toggle('ui-tone-warning', value === 'lecet');

                    if (value) {
                        rated += 1;
                        counts[value] = (counts[value] || 0) + 1;
                    }
                });

                if (progress) {
                    progress.textContent = `${rated} dari ${items.length} item dinilai`;
                }

                badges.forEach((badge) => {
                    badge.textContent = `${badge.dataset.countLabel}: ${counts[badge.dataset.countFor] || 0}`;
                });

                return rated;
            }

            document.addEventListener('change', (event) => {
                if (event.target.matches(radioSelector)) {
                    refresh();
                }
            });

            form.addEventListener('submit', (event) => {
                const submitter = event.submitter;
                const finalizing = !submitter || !submitter.hasAttribute('data-skip-validation');

                if (finalizing && form.hasAttribute('data-require-all')) {
                    const missing = items.find((item) => !valueOf(item));

                    if (missing) {
                        event.preventDefault();
                        event.stopImmediatePropagation();
                        missing.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        missing.classList.add('ui-flag', 'ui-tone-danger');
                        alert('Masih ada item yang belum dinilai. Pilih kondisi untuk setiap item.');
                        return;
                    }
                }

                if (finalizing && form.dataset.confirm && !confirm(form.dataset.confirm)) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                }
            }, true);

            refresh();
        });
    })();
</script>

</main>
</div>
<script>
    // Konfirmasi sebelum menghapus data
    document.querySelectorAll('form[data-konfirmasi]').forEach(function (f) {
        f.addEventListener('submit', function (ev) {
            if (!confirm(f.dataset.konfirmasi)) ev.preventDefault();
        });
    });
</script>
</body>
</html>


    </main>

    <footer class="app-footer">
        <span>© <?= date('Y') ?> INVENTRA</span>
        <span>Laboratory Asset Management System</span>
    </footer>

</div>
</div>

<script>
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');

    if (sidebar) {
        sidebar.classList.toggle('show');
    }
}

document.addEventListener('click', function(event) {
    const sidebar = document.getElementById('sidebar');
    const menuButton = document.querySelector('.mobile-menu');

    if (!sidebar || window.innerWidth > 768) return;

    if (
        !sidebar.contains(event.target) &&
        menuButton &&
        !menuButton.contains(event.target)
    ) {
        sidebar.classList.remove('show');
    }
});
</script>

</body>
</html>

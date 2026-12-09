<script>
try {
    if (localStorage.getItem('victoria.sidebar.collapsed') === 'true') {
        document.documentElement.classList.add('sidebar-collapsed');
    }
} catch (error) {
    console.warn('Sidebar preference could not be loaded.', error);
}
</script>

        <!-- Page Content Ends Here -->
        </div> <!-- Closes the flex container from header.php -->

        <!-- Optional Fixed Bottom Bar (e.g., for quick actions or status) -->
        <!-- You can remove this if not needed -->
      
    </div> <!-- Closes body flex -->
    
    <script>
document.addEventListener('click', function(e) {
    const toggle = document.getElementById('notification-toggle');
    const container = toggle?.parentElement;
    if (!container?.contains(e.target)) {
        toggle.checked = false;
    }
});
<script>
document.addEventListener('DOMContentLoaded', () => {
    const btn = document.querySelector('#notification-bell-btn');
    const dropdown = document.querySelector('#notification-dropdown');

    if (!btn || !dropdown) return;

    btn.addEventListener('click', (e) => {
        e.stopPropagation();
        dropdown.classList.toggle('hidden');
    });

    document.addEventListener('click', (e) => {
        if (!dropdown.contains(e.target) && !btn.contains(e.target)) {
            dropdown.classList.add('hidden');
        }
    });
});
</script>
</script>

</body>
</html>
document.addEventListener('DOMContentLoaded', function() {
    // 1. Toggle Profile Dropdown
    const profileDropdown = document.getElementById('profileDropdown');
    if (profileDropdown) {
        // Toggle dropdown when clicking on profile area
        profileDropdown.addEventListener('click', function(e) {
            e.stopPropagation();
            this.classList.toggle('active');
        });

        // Close dropdown when clicking outside
        document.addEventListener('click', function() {
            profileDropdown.classList.remove('active');
        });

        // Prevent dropdown from closing when clicking inside it
        const dropdownContent = profileDropdown.querySelector('.dropdown-content');
        if (dropdownContent) {
            dropdownContent.addEventListener('click', function(e) {
                e.stopPropagation();
            });
        }
    }

    // 2. Toggle Sidebar on Mobile
    const toggleSidebar = document.querySelector('.toggle-sidebar');
    const sidebar = document.querySelector('.sidebar');
    if (toggleSidebar && sidebar) {
        toggleSidebar.addEventListener('click', function() {
            sidebar.classList.toggle('active');
        });
    }

    // 3. Toggle Submenus
    const hasSubmenu = document.querySelectorAll('.has-submenu');
    if (hasSubmenu.length) {
        hasSubmenu.forEach(item => {
            const link = item.querySelector('a');
            if (link) {
                link.addEventListener('click', function(e) {
                    e.preventDefault();
                    
                    // Close other submenus first
                    hasSubmenu.forEach(otherItem => {
                        if (otherItem !== item && otherItem.classList.contains('active')) {
                            otherItem.classList.remove('active');
                        }
                    });
                    
                    // Toggle current submenu
                    item.classList.toggle('active');
                });
            }
        });
    }

});
// ============
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.querySelector('.sidebar');

    menuToggle.addEventListener('click', () => {
        sidebar.classList.toggle('collapsed');
    });



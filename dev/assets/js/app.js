document.addEventListener('DOMContentLoaded', function () {
    var shell = document.querySelector('.app-shell');
    var sidebar = document.getElementById('appSidebar');
    var sidebarToggle = document.getElementById('btnSidebarToggle');
    var mobileBreakpoint = window.matchMedia('(max-width: 991.98px)');

    var closeSidebar = function () {
        if (!shell) {
            return;
        }

        shell.classList.remove('sidebar-open');
    };

    if (sidebarToggle && shell) {
        sidebarToggle.addEventListener('click', function () {
            shell.classList.toggle('sidebar-open');
        });
    }

    document.addEventListener('click', function (event) {
        if (!shell || !sidebar || !mobileBreakpoint.matches) {
            return;
        }

        if (!shell.classList.contains('sidebar-open')) {
            return;
        }

        var target = event.target;
        var clickedInsideSidebar = sidebar.contains(target);
        var clickedToggle = sidebarToggle ? sidebarToggle.contains(target) : false;

        if (!clickedInsideSidebar && !clickedToggle) {
            closeSidebar();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeSidebar();
        }
    });

    window.addEventListener('resize', function () {
        if (!mobileBreakpoint.matches) {
            closeSidebar();
        }
    });

    var revealNodes = document.querySelectorAll('.reveal');
    revealNodes.forEach(function (node, index) {
        node.style.animationDelay = String(index * 70) + 'ms';
    });
});

<script>
function getQueryParam(name) {
    const urlParams = new URLSearchParams(window.location.search);
    return urlParams.get(name);
}

// Define functions in global scope FIRST (before initialization)
window.showSection = function(sectionId) {
    // Show/hide sections
    document.querySelectorAll('.settings-section').forEach(section => {
        section.classList.remove('active');
    });
    const section = document.getElementById(sectionId);
    if (section) section.classList.add('active');
    const hashValue = window.location.hash.substring(1);
    // Update all forms with current tab information
    document.querySelectorAll('input[name="current_tab"]').forEach(input => {
        input.value = sectionId;
    });

    

    // Add current_tab as hidden input to all forms in settings (including both settings-form and no-background-form)
    document.querySelectorAll('.settings-form, .no-background-form, form[action*="admin"]').forEach(form => {
        let tabInput = form.querySelector('input[name="current_tab"]');
        if (!tabInput) {
            tabInput = document.createElement('input');
            tabInput.type = 'hidden';
            tabInput.name = 'current_tab';
            form.appendChild(tabInput);
        }
        tabInput.value = sectionId;
    });

    // The tab is part of the address, not a page of its own: replaced, never pushed, so one Back leaves the settings page
    const url = new URL(window.location);
    url.searchParams.set("tab", sectionId);
    window.history.replaceState(window.history.state, "", url);

};

// The open section (the server opens ?tab=, the kit's pane tabs switch them): every form's current_tab follows it, so a save comes back to it.
// Runs on a normal load and on a pjax visit.
(function initSettingsTabs() {
    function doInit() {
        let activeTab = getQueryParam("tab") || "brandSettings";
        // The store links live on the App Updates tab; old ?tab=mobileLinks bookmarks keep working.
        if (activeTab === 'mobileLinks') {
            activeTab = 'appVersionsSettings';
        }
        // A section may be absent on pages that don't render every tab (e.g. the
        // Third Party page), or a removed tab may linger in a bookmark. Fall back
        // to the first section actually present so we never target a missing id.
        if (!document.getElementById(activeTab)) {
            const firstSection = document.querySelector('.settings-section');
            activeTab = firstSection ? firstSection.id : 'brandSettings';
        }
        try {
            showSection(activeTab);
        } catch (e) {
            // Never let a downstream error leave the panel blank; the
            // server-rendered section stays visible regardless.
            console.error('settings init failed', e);
        }
    }

    panelReady(doInit);
    // a pjax visit runs this script again, so doInit has already run for it; the click is delegated once per document
    if (!window.__settingsTabClick) {
        window.__settingsTabClick = true;
        document.addEventListener('click', function (e) {
            var tab = e.target.closest('.pnl-settings .pnl-tab[data-section]');
            if (tab) { showSection(tab.getAttribute('data-section')); }
        });
    }
})();
</script>

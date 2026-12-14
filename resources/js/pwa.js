const manifest = document.querySelector('link[rel="manifest"]');
if (manifest && window.isSecureContext) {
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register(new URL('service-worker.js', manifest.href), { updateViaCache: 'none' })
            .catch(error => console.warn('SeaOil could not register its service worker.', error));
    }

    const installer = document.querySelector('[data-install-seaoil]');
    if (installer) {
        const button = installer.querySelector('button');
        const help = installer.querySelector('#seaoil-install-help');
        const standalone = window.matchMedia('(display-mode: standalone)');
        const installedKey = 'seaoil:installed';
        let deferredInstall;
        let installed = false;

        try {
            installed = localStorage.getItem(installedKey) === '1';
        } catch {
            // Installation also works when browser storage is disabled.
        }

        function updateVisibility() {
            installer.hidden = installed || standalone.matches || navigator.standalone === true;
        }

        function rememberInstallation(value) {
            installed = value;
            try {
                if (value) localStorage.setItem(installedKey, '1');
                else localStorage.removeItem(installedKey);
            } catch {
                // The current page still reflects the installation state.
            }
            updateVisibility();
        }

        function showHelp(show) {
            help.hidden = !show;
            button.setAttribute('aria-expanded', String(show));
        }

        window.addEventListener('beforeinstallprompt', event => {
            event.preventDefault();
            deferredInstall = event;
            rememberInstallation(false);
            showHelp(false);
        });
        window.addEventListener('appinstalled', () => rememberInstallation(true));
        standalone.addEventListener('change', updateVisibility);

        button.addEventListener('click', async () => {
            if (!deferredInstall) {
                showHelp(help.hidden);
                return;
            }

            const installPrompt = deferredInstall;
            deferredInstall = null;
            button.disabled = true;
            try {
                await installPrompt.prompt();
                if ((await installPrompt.userChoice).outcome === 'accepted') rememberInstallation(true);
            } catch {
                showHelp(true);
            } finally {
                button.disabled = false;
            }
        });
        updateVisibility();
    }
}

const connectionNotice = document.querySelector('[data-station-offline]');
const submitting = new Set();

function updateConnectionNotice() {
    connectionNotice.hidden = navigator.onLine;
    if (navigator.onLine) document.querySelectorAll('[data-form-offline]').forEach(notice => notice.remove());
}

if (connectionNotice) {
    window.addEventListener('online', updateConnectionNotice);
    window.addEventListener('offline', updateConnectionNotice);
    updateConnectionNotice();

    document.addEventListener('submit', event => {
        const form = event.target;
        const method = event.submitter?.getAttribute('formmethod') || form.getAttribute('method') || 'get';
        if (event.defaultPrevented || method.toLowerCase() !== 'post') return;

        if (!navigator.onLine) {
            event.preventDefault();
            const dialog = form.closest('dialog[open]') ?? form.querySelector('dialog[open]');
            const container = dialog?.querySelector('.station-payment-body') ?? dialog ?? form;
            if (!container.querySelector('[data-form-offline]')) {
                const notice = document.createElement('p');
                notice.className = 'alert alert-warning mb-2';
                notice.dataset.formOffline = '';
                notice.setAttribute('role', 'alert');
                notice.textContent = connectionNotice.textContent.trim();
                container.prepend(notice);
            }
            return;
        }

        if (submitting.has(form)) {
            event.preventDefault();
            return;
        }
        submitting.add(form);
        form.setAttribute('aria-busy', 'true');
    });

    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            submitting.forEach(form => form.removeAttribute('aria-busy'));
            submitting.clear();
        }
        updateConnectionNotice();
    });
}

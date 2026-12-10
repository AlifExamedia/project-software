// Lists the open windows of VS Code or Chrome as JSON.
// Usage: osascript -l JavaScript windows.js <vscode|chrome>
//
// VS Code has no scripting dictionary, so its windows are read through
// System Events, which needs the Accessibility permission. Chrome is asked
// directly, which needs the Automation permission. Neither app is launched:
// running() is checked first.

const BUNDLES = {
    vscode: 'com.microsoft.VSCode',
    chrome: 'com.google.Chrome',
};

// osascript calls run() with the command-line arguments.
// eslint-disable-next-line no-unused-vars
function run(argv) {
    const target = argv[0];

    if (!BUNDLES[target]) {
        return JSON.stringify({
            running: false,
            windows: [],
            error: 'unknown_app',
        });
    }

    try {
        if (!Application(BUNDLES[target]).running()) {
            return JSON.stringify({ running: false, windows: [], error: null });
        }

        const windows = target === 'vscode' ? vscodeWindows() : chromeWindows();

        return JSON.stringify({ running: true, windows, error: null });
    } catch (error) {
        return JSON.stringify({
            running: true,
            windows: [],
            error: classify(error),
            message: String(error && error.message ? error.message : error),
        });
    }
}

function vscodeWindows() {
    const processes = Application('System Events').applicationProcesses.whose({
        bundleIdentifier: BUNDLES.vscode,
    })();

    const windows = [];

    processes.forEach((process) => {
        process.windows().forEach((window) => {
            const title = window.name() || '';

            if (title === '') {
                return;
            }

            windows.push({
                id: title,
                title,
                minimized: attribute(window, 'AXMinimized') === true,
                tabs: null,
            });
        });
    });

    return windows;
}

function chromeWindows() {
    const windows = [];

    Application(BUNDLES.chrome)
        .windows()
        .forEach((window) => {
            try {
                windows.push({
                    id: String(window.id()),
                    title:
                        window.activeTab().title() ||
                        window.name() ||
                        'Untitled',
                    minimized: window.minimized() === true,
                    tabs: window.tabs.length,
                    incognito: window.mode() === 'incognito',
                });
            } catch {
                // A window that closes while it is being read is skipped.
            }
        });

    return windows;
}

function attribute(element, name) {
    try {
        return element.attributes.byName(name).value();
    } catch {
        return null;
    }
}

function classify(error) {
    const message = String(error && error.message ? error.message : error);
    const number = error && error.errorNumber;

    if (
        message.indexOf('assistive') !== -1 ||
        number === -25211 ||
        number === -1719
    ) {
        return 'accessibility';
    }

    if (number === -1743 || message.indexOf('Not authorized') !== -1) {
        return 'automation';
    }

    return 'unknown';
}

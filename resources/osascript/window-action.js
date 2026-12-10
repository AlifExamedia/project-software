// Focuses or closes one window of VS Code or Chrome, and reports the result as JSON.
// Usage: osascript -l JavaScript window-action.js <vscode|chrome> <focus|close> <title|folder|id> <value>
//
// VS Code windows have no stable id, so they are found by their exact title, or
// by the folder name in it ("file.php — my-project"). The window is looked up
// and acted on in this one script, so a title that changes in between can't
// make it act on another window.

const BUNDLES = {
    vscode: 'com.microsoft.VSCode',
    chrome: 'com.google.Chrome',
};

// osascript calls run() with the command-line arguments.
// eslint-disable-next-line no-unused-vars
function run(argv) {
    const [target, action, matchType, value] = argv;

    if (!BUNDLES[target] || (action !== 'focus' && action !== 'close')) {
        return JSON.stringify({ ok: false, error: 'invalid_arguments' });
    }

    try {
        const app = Application(BUNDLES[target]);

        if (!app.running()) {
            return JSON.stringify({ ok: false, error: 'not_running' });
        }

        const found =
            target === 'vscode'
                ? actOnVsCodeWindow(app, action, matchType, value)
                : actOnChromeWindow(app, action, value);

        return JSON.stringify(
            found
                ? { ok: true, error: null }
                : { ok: false, error: 'not_found' },
        );
    } catch (error) {
        return JSON.stringify({
            ok: false,
            error: classify(error),
            message: String(error && error.message ? error.message : error),
        });
    }
}

function actOnVsCodeWindow(app, action, matchType, value) {
    const processes = Application('System Events').applicationProcesses.whose({
        bundleIdentifier: BUNDLES.vscode,
    })();

    for (const process of processes) {
        // While VS Code's `code` CLI runs, System Events can list a process
        // that is gone a moment later: skip it.
        let processWindows;

        try {
            processWindows = process.windows();
        } catch (error) {
            if (classify(error) !== 'unknown') {
                throw error;
            }

            continue;
        }

        for (const window of processWindows) {
            const title = window.name() || '';

            if (!matches(title, matchType, value)) {
                continue;
            }

            restore(window);

            if (action === 'focus') {
                window.actions.byName('AXRaise').perform();
                app.activate();

                return true;
            }

            const closeButtons = window.buttons.whose({
                subrole: 'AXCloseButton',
            })();

            if (closeButtons.length > 0) {
                closeButtons[0].click();
            } else {
                // No close button exposed: raise the window and use VS Code's own
                // "Close Window" shortcut instead.
                window.actions.byName('AXRaise').perform();
                app.activate();
                delay(0.2);
                Application('System Events').keystroke('w', {
                    using: ['command down', 'shift down'],
                });
            }

            return true;
        }
    }

    return false;
}

function actOnChromeWindow(app, action, value) {
    const id = String(value);
    const window = app
        .windows()
        .find((candidate) => String(candidate.id()) === id);

    if (!window) {
        return false;
    }

    if (action === 'close') {
        window.close();

        return true;
    }

    if (window.minimized()) {
        window.minimized = false;
    }

    window.index = 1;
    app.activate();

    return true;
}

// VS Code's default title is "[●] file — folder[ — profile] — app".
function matches(title, matchType, value) {
    if (matchType === 'title') {
        return title === value;
    }

    if (matchType === 'folder') {
        return (
            title
                .split(/\s+[—–-]\s+/)
                .map((part) => part.trim())
                .indexOf(value) !== -1
        );
    }

    return false;
}

function restore(window) {
    try {
        if (window.attributes.byName('AXMinimized').value() === true) {
            window.attributes.byName('AXMinimized').value = false;
        }
    } catch {
        // Not every window exposes AXMinimized.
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

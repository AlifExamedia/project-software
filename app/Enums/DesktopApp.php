<?php

namespace App\Enums;

enum DesktopApp: string
{
    case VsCode = 'vscode';
    case Chrome = 'chrome';

    public function label(): string
    {
        return match ($this) {
            self::VsCode => 'Visual Studio Code',
            self::Chrome => 'Google Chrome',
        };
    }

    /**
     * The macOS bundle identifier, used by `open -b` and by AppleScript.
     */
    public function bundleIdentifier(): string
    {
        return match ($this) {
            self::VsCode => 'com.microsoft.VSCode',
            self::Chrome => 'com.google.Chrome',
        };
    }
}

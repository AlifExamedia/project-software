/**
 * Turns terminal output into styled segments: SGR colour codes become styles;
 * cursor movement, screen clearing and title codes are dropped; a carriage
 * return (progress bars) keeps only the text written after it on that line.
 */

export type AnsiStyle = {
    color?: string;
    backgroundColor?: string;
    fontWeight?: 'bold';
    opacity?: number;
    fontStyle?: 'italic';
    textDecoration?: 'underline';
};

export type AnsiSegment = {
    text: string;
    style: AnsiStyle;
};

// The 16 base colours, tuned for the dark output panel.
const BASE_COLOURS = [
    '#3f3f46', // black
    '#f87171', // red
    '#4ade80', // green
    '#facc15', // yellow
    '#60a5fa', // blue
    '#e879f9', // magenta
    '#22d3ee', // cyan
    '#e4e4e7', // white
    '#71717a', // bright black
    '#fca5a5', // bright red
    '#86efac', // bright green
    '#fde047', // bright yellow
    '#93c5fd', // bright blue
    '#f0abfc', // bright magenta
    '#67e8f9', // bright cyan
    '#fafafa', // bright white
];

function colour256(index: number): string | undefined {
    if (index < 16) {
        return BASE_COLOURS[index];
    }

    if (index < 232) {
        const value = index - 16;
        const steps = [0, 95, 135, 175, 215, 255];
        const red = steps[Math.floor(value / 36) % 6];
        const green = steps[Math.floor(value / 6) % 6];
        const blue = steps[value % 6];

        return `rgb(${red}, ${green}, ${blue})`;
    }

    if (index < 256) {
        const grey = 8 + (index - 232) * 10;

        return `rgb(${grey}, ${grey}, ${grey})`;
    }

    return undefined;
}

// Escape sequences that don't set colours: OSC (titles, links), CSI other than
// "m" (cursor, erase), and charset or keypad switches. Built from ESC with
// RegExp, as escape characters in regex literals are flagged by the linter.
const ESC = String.fromCharCode(27);
const BEL = String.fromCharCode(7);
const OSC = new RegExp(`${ESC}\\][^${BEL}${ESC}]*(?:${BEL}|${ESC}\\\\)`, 'g');
const NON_SGR_CSI = new RegExp(`${ESC}\\[[0-9;?<>=]*[A-Za-ln-z@\`]`, 'g');
const OTHER_ESCAPES = new RegExp(
    `${ESC}[()#][A-Za-z0-9]|${ESC}[=>78DEHMNOc]`,
    'g',
);
const SGR = new RegExp(`${ESC}\\[([0-9;]*)m`, 'g');
const STRAY_ESC = new RegExp(ESC, 'g');

function applyCarriageReturns(text: string): string {
    return text
        .replace(/\r\n/g, '\n')
        .split('\n')
        .map((line) => {
            if (!line.includes('\r')) {
                return line;
            }

            const parts = line.split('\r').filter((part) => part !== '');

            return parts.length > 0 ? parts[parts.length - 1] : '';
        })
        .join('\n');
}

function applyCodes(codes: number[], style: AnsiStyle): AnsiStyle {
    const next: AnsiStyle = { ...style };

    for (let index = 0; index < codes.length; index++) {
        const code = codes[index];

        if (code === 0) {
            for (const key of Object.keys(next)) {
                delete next[key as keyof AnsiStyle];
            }
        } else if (code === 1) {
            next.fontWeight = 'bold';
        } else if (code === 2) {
            next.opacity = 0.65;
        } else if (code === 3) {
            next.fontStyle = 'italic';
        } else if (code === 4) {
            next.textDecoration = 'underline';
        } else if (code === 22) {
            delete next.fontWeight;
            delete next.opacity;
        } else if (code === 23) {
            delete next.fontStyle;
        } else if (code === 24) {
            delete next.textDecoration;
        } else if (code >= 30 && code <= 37) {
            next.color = BASE_COLOURS[code - 30];
        } else if (code >= 90 && code <= 97) {
            next.color = BASE_COLOURS[code - 90 + 8];
        } else if (code === 39) {
            delete next.color;
        } else if (code >= 40 && code <= 47) {
            next.backgroundColor = BASE_COLOURS[code - 40];
        } else if (code >= 100 && code <= 107) {
            next.backgroundColor = BASE_COLOURS[code - 100 + 8];
        } else if (code === 49) {
            delete next.backgroundColor;
        } else if (code === 38 || code === 48) {
            const property = code === 38 ? 'color' : 'backgroundColor';

            if (codes[index + 1] === 5) {
                next[property] = colour256(codes[index + 2] ?? -1);
                index += 2;
            } else if (codes[index + 1] === 2) {
                const [red, green, blue] = codes.slice(index + 2, index + 5);
                next[property] =
                    `rgb(${red ?? 0}, ${green ?? 0}, ${blue ?? 0})`;
                index += 4;
            }
        }
    }

    return next;
}

export function parseAnsi(raw: string): AnsiSegment[] {
    const text = applyCarriageReturns(
        raw
            .replace(OSC, '')
            .replace(NON_SGR_CSI, '')
            .replace(OTHER_ESCAPES, ''),
    );

    const segments: AnsiSegment[] = [];
    let style: AnsiStyle = {};
    let lastIndex = 0;

    for (const match of text.matchAll(SGR)) {
        const index = match.index ?? 0;

        if (index > lastIndex) {
            segments.push({ text: text.slice(lastIndex, index), style });
        }

        const codes = match[1] === '' ? [0] : match[1].split(';').map(Number);
        style = applyCodes(codes, style);
        lastIndex = index + match[0].length;
    }

    if (lastIndex < text.length) {
        segments.push({ text: text.slice(lastIndex), style });
    }

    // Drop any stray escape characters left behind by unknown sequences.
    return segments.map((segment) => ({
        ...segment,
        text: segment.text.replace(STRAY_ESC, ''),
    }));
}

/**
 * Plain text, for copying to the clipboard.
 */
export function stripAnsi(raw: string): string {
    return parseAnsi(raw)
        .map((segment) => segment.text)
        .join('');
}

import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

/**
 * Unwrap CSS `@layer` blocks and convert Media Query Level 4 range syntax so
 * older Smart TV browsers (Android TV WebView, Samsung Tizen, LG webOS,
 * BrowseHere, TV Bro on Chromium < 108) apply the entire TV display stylesheet.
 */
function unwrapCssLayers(css) {
    let out = '';
    let i = 0;
    const len = css.length;

    const skipString = (start) => {
        const quote = css[start];
        let pos = start + 1;
        while (pos < len) {
            if (css[pos] === '\\') {
                pos += 2;
                continue;
            }
            if (css[pos] === quote) {
                return pos + 1;
            }
            pos += 1;
        }
        return len;
    };

    const skipComment = (start) => {
        const end = css.indexOf('*/', start + 2);
        return end === -1 ? len : end + 2;
    };

    while (i < len) {
        if (css[i] === '"' || css[i] === "'") {
            const next = skipString(i);
            out += css.slice(i, next);
            i = next;
            continue;
        }
        if (css[i] === '/' && css[i + 1] === '*') {
            const next = skipComment(i);
            out += css.slice(i, next);
            i = next;
            continue;
        }

        if (css.startsWith('@layer', i) && (i === 0 || !/[a-zA-Z0-9_-]/.test(css[i - 1]))) {
            const afterKeyword = css[i + 6] ?? '';
            if (afterKeyword === '' || /[\s{;]/.test(afterKeyword)) {
                let cursor = i + 6;
                while (cursor < len && css[cursor] !== '{' && css[cursor] !== ';') {
                    if (css[cursor] === '"' || css[cursor] === "'") {
                        cursor = skipString(cursor);
                    } else if (css[cursor] === '/' && css[cursor + 1] === '*') {
                        cursor = skipComment(cursor);
                    } else {
                        cursor += 1;
                    }
                }

                if (cursor < len && css[cursor] === ';') {
                    i = cursor + 1;
                    continue;
                }

                if (cursor < len && css[cursor] === '{') {
                    const bodyStart = cursor + 1;
                    let depth = 1;
                    let pos = bodyStart;
                    while (pos < len && depth > 0) {
                        if (css[pos] === '"' || css[pos] === "'") {
                            pos = skipString(pos);
                            continue;
                        }
                        if (css[pos] === '/' && css[pos + 1] === '*') {
                            pos = skipComment(pos);
                            continue;
                        }
                        if (css[pos] === '{') {
                            depth += 1;
                        } else if (css[pos] === '}') {
                            depth -= 1;
                        }
                        pos += 1;
                    }
                    const inner = css.slice(bodyStart, pos - 1);
                    out += unwrapCssLayers(inner);
                    i = pos;
                    continue;
                }
            }
        }

        out += css[i];
        i += 1;
    }

    return out;
}

function normalizeSmartTvCss(css) {
    let result = unwrapCssLayers(css);
    result = result.replace(/\(\s*(width|height)\s*<=\s*([^)]+)\)/g, '(max-$1:$2)');
    result = result.replace(/\(\s*(width|height)\s*>=\s*([^)]+)\)/g, '(min-$1:$2)');
    return result;
}

function smartTvCssCompat() {
    return {
        name: 'smart-tv-css-compat',
        enforce: 'post',
        transform(code, id) {
            const cleanId = id.split('?')[0].replace(/\\/g, '/');
            if (cleanId.endsWith('/resources/css/tv.css')) {
                return {
                    code: normalizeSmartTvCss(code),
                    map: null,
                };
            }
            return null;
        },
        generateBundle(_options, bundle) {
            for (const [fileName, asset] of Object.entries(bundle)) {
                if (asset.type !== 'asset') {
                    continue;
                }
                const isTvCss = fileName.endsWith('.css')
                    && (asset.names?.includes('tv.css') || /(^|\/)tv-[^/]+\.css$/.test(fileName));
                if (!isTvCss) {
                    continue;
                }
                const raw = typeof asset.source === 'string'
                    ? asset.source
                    : Buffer.from(asset.source).toString('utf8');
                asset.source = normalizeSmartTvCss(raw);
            }
        },
    };
}

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/css/tv.css',
                'resources/js/tv-player.js',
            ],
            refresh: true,
            fonts: [
                bunny('Plus Jakarta Sans', {
                    weights: [400, 500, 600, 700, 800],
                }),
                bunny('Atkinson Hyperlegible', {
                    weights: [400, 700],
                }),
                bunny('Noto Naskh Arabic', {
                    weights: [400, 600, 700],
                }),
            ],
        }),
        tailwindcss(),
        smartTvCssCompat(),
    ],
    build: {
        target: ['chrome79', 'safari13', 'firefox78'],
        cssTarget: ['chrome79', 'safari13', 'firefox78'],
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});

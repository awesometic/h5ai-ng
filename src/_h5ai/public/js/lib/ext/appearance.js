const {dom} = require('../util');
const config = require('../config');
const allsettings = require('../core/settings');

const win = global.window;
// 400 days, the longest a browser keeps a cookie
const maxAge = 400 * 24 * 60 * 60;
// '' stands for the site default; a Map, because "constructor" is a valid theme ID
const labels = new Map([
    ['', ['themeDefault', 'Site default']],
    ['light', ['themeLight', 'Light']],
    ['dark', ['themeDark', 'Dark']]
]);
const blockTpl =
        `<div id="appearance-settings" class="block">
            <h1 id="appearance-heading" class="l10n-theme">Theme</h1>
            <div role="group" aria-labelledby="appearance-heading"></div>
        </div>`;
const buttonTpl = '<button type="button" class="button theme" aria-pressed="false"></button>';
let applied = false;


// the installation's path as the browser spells it, or null if no cookie path is safe to derive from it
const getCookiePath = root => {
    if (!(/^\/(?!\/)([^?#;\\\p{Cc}]*\/)?$/u).test(root) || root.split('/').some(part => (/^(\.|%2e){1,2}$/i).test(part))) {
        return null;
    }
    return new win.URL(root, win.location.origin).pathname;
};

// an empty ID removes the stored choice
const apply = (cookieName, path, id) => {
    // no write for an address the path does not cover, and one reload per document under key repeat
    if (applied || !win.location.pathname.startsWith(path)) {
        return;
    }
    applied = true;
    const secure = win.location.protocol === 'https:' ? '; Secure' : '';
    win.document.cookie = `${cookieName}=${id}; Path=${path}; Max-Age=${id ? maxAge : 0}; SameSite=Lax${secure}`;
    win.location.reload();
};

const init = () => {
    const {choices, cookieName} = config.appearance || {};
    const path = getCookiePath(allsettings.rootHref);
    if (!choices || !cookieName || !path) {
        return;
    }

    const $html = dom('html');
    const selected = $html.attr('data-appearance-override') === '1' ? $html.attr('data-appearance-id') : '';
    const $block = dom(blockTpl);
    const $group = $block.find('[role="group"]');

    ['', ...choices].forEach(id => {
        const $button = dom(buttonTpl)
            .on('click', () => apply(cookieName, path, id))
            .appTo($group);
        if (labels.has(id)) {
            const [key, text] = labels.get(id);
            $button.addCls('l10n-' + key).text(text);
        } else {
            // the title keeps a truncated name readable
            $button.attr('title', id).text(id);
        }
        if (id === selected) {
            $button.addCls('active').attr('aria-pressed', 'true');
        }
    });

    $block.appTo('#sidebar');
};


init();

const {dom, awaitReady} = require('./util');
const config = require('./config');

const name = dom('script[data-module]').attr('data-module');
const query = {
    action: 'get',
    setup: true,
    options: true,
    types: true
};

if (name === 'index') {
    query.theme = true;
    query.appearance = true;
    // asks for the icons of the theme this page was rendered with, even if the stored choice has changed since
    const appearanceId = dom('html').attr('data-appearance-id');
    if (appearanceId !== null) {
        query.appearanceId = appearanceId;
    }
    query.langs = true;
} else if (name === 'info') {
    query.refresh = true;
} else {
    throw new Error(`no-main-module: '${name}'`);
}

config._update(query)
    .then(() => awaitReady())
    .then(() => require(`./main/${name}.js`));

const {test, assert} = require('scar');
const reqlib = require('../../../util/reqlib');
const config = reqlib('config');

test('core.resource applies exact themed icons before base icons', () => {
    const imagesHref = '/share/_h5ai/public/images/';
    const indexHref = '/share/_h5ai/public/index.php';
    config.setup = {PUBLIC_HREF: '/share/_h5ai/public/'};
    config.theme = {'txt-js': 'comity/txt-js.svg', 'txt-md': 'comity/txt-md.svg', txt: 'custom/txt.png'};
    config.appearance = {
        types: {
            'txt-md': indexHref + '?icon=type%3Atxt-md',
            txt: indexHref + '?icon=type%3Atxt'
        },
        ui: {}
    };

    try {
        const {icon} = reqlib('core/resource');
        assert.equal(icon('txt-md'), config.appearance.types['txt-md']);
        assert.equal(icon('txt-js'), imagesHref + 'themes/comity/txt-js.svg');
        assert.equal(icon('txt-xml'), config.appearance.types.txt);
        assert.equal(icon('folder-page'), imagesHref + 'themes/default/folder-page.svg');
        assert.equal(icon('ar-zip'), imagesHref + 'themes/default/ar.svg');
        assert.equal(icon('unknown'), imagesHref + 'themes/default/file.svg');

        Reflect.deleteProperty(config, 'appearance');
        assert.equal(icon('txt-js'), imagesHref + 'themes/comity/txt-js.svg');
        assert.equal(icon('txt-xml'), imagesHref + 'themes/custom/txt.png');
    } finally {
        Reflect.deleteProperty(config, 'setup');
        Reflect.deleteProperty(config, 'theme');
        Reflect.deleteProperty(config, 'appearance');
    }
});

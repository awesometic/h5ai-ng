const {dom} = require('../../util');
const server = require('../../server');
const allsettings = require('../../core/settings');
const preview = require('./preview');

const settings = Object.assign({
    enabled: false,
    size: null,
    types: []
}, allsettings['preview-img']);
const tpl = '<img id="pv-content-img"/>';

const updateGui = () => {
    const el = dom('#pv-content-img')[0];
    if (!el) {
        return;
    }

    const elW = el.offsetWidth;

    const labels = [preview.item.label];
    if (!settings.size) {
        const elNW = el.naturalWidth;
        const elNH = el.naturalHeight;
        labels.push(String(elNW) + 'x' + String(elNH));
        labels.push(String((100 * elW / elNW).toFixed(0)) + '%');
    }
    preview.setLabels(labels);
};

const requestSample = href => {
    return server.request({
        action: 'get',
        thumbs: [{
            type: 'img',
            href,
            width: settings.size,
            height: 0
        }]
    }).then(json => {
        return json && json.thumbs && json.thumbs[0] ? json.thumbs[0] : null;
    });
};

const load = item => {
    return Promise.resolve(item.absHref)
        .then(href => {
            // no sample, as for an .ico, does not mean the browser cannot show the file itself
            return settings.size ? requestSample(href).then(sample => sample || href) : href;
        })
        .then(href => new Promise(resolve => {
            const $el = dom(tpl)
                .on('load', () => resolve($el))
                .on('error', () => resolve(null))
                .attr('src', href);
        }));
};

const init = () => {
    if (settings.enabled) {
        preview.register(settings.types, load, updateGui);
    }
};

init();

const {includes} = require('../util');
const config = require('../config');
const settings = require('./settings');

const imagesHref = settings.publicHref + 'images/';
const uiHref = imagesHref + 'ui/';
const themesHref = imagesHref + 'themes/';
const defaultThemeHref = themesHref + 'default/';
const defaultIcons = ['file', 'folder', 'folder-page', 'folder-parent', 'ar', 'aud', 'bin', 'img', 'txt', 'vid', 'x'];


const getHref = (icons, id) => icons && Object.prototype.hasOwnProperty.call(icons, id) ? icons[id] : undefined;

const image = id => getHref(config.appearance?.ui, id) || uiHref + id + '.svg';

const themedIcon = id => {
    const appearanceHref = getHref(config.appearance?.types, id);
    const legacyHref = getHref(config.theme, id);
    return appearanceHref || (legacyHref ? themesHref + legacyHref : undefined);
};

const icon = id => {
    const baseId = (id || '').split('-')[0];
    const href = themedIcon(id) || themedIcon(baseId);

    if (href) {
        return href;
    }

    if (includes(defaultIcons, id)) {
        return defaultThemeHref + id + '.svg';
    }

    if (includes(defaultIcons, baseId)) {
        return defaultThemeHref + baseId + '.svg';
    }

    return defaultThemeHref + 'file.svg';
};


module.exports = {
    image,
    icon
};

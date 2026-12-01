# Themes

A theme is one folder that holds the colors of the interface and, if you like, its own icons.
`dark` ships with h5ai-ng.
Without a theme the interface keeps its light look.

This guide is for whoever runs the server: you need to edit `options.json`, and to add folders if you make a theme.

## Use a theme

To make a theme the site default, name it in `view.appearance` in `_h5ai/private/conf/options.json` (Docker: `/config/h5ai/_h5ai/private/conf/options.json`):

```json
"view": {
    "appearance": "dark"
}
```

A new installation has the line, set to `"light"`.
An `options.json` kept from an older version does not have it, which also means light; add it to the `view` block you have.
Every visitor who has not chosen a theme sees it.
Reload the page after a change.

A name that matches no valid theme shows the light look, and the PHP error log says why; see [Check a theme](#check-a-theme).

## Visitor choice

The **Theme** block in the sidebar offers **Site default**, **Light**, **Dark** and, by folder name, every other valid theme.
Choosing one reloads the folder.
Each valid theme in `bundled` and in your themes folder is offered, so keep an unfinished theme somewhere else.

* The choice stays in a cookie in that browser, for the path h5ai-ng is installed under, for up to 400 days.
  Its name starts with `h5ai-appearance-`.
  The server reads it and never writes it.
* **Site default** removes the cookie.
* While a chosen theme is missing or invalid, the visitor sees the site default.
  If the theme comes back before the visitor picks again, the old choice applies again.
* The visitor's system setting is not read.
* Choosing a theme needs JavaScript.
  The plain list shows a theme that was chosen before.
* With `view.disableSidebar` there is no Theme block; a theme chosen before still applies.

## Where themes live

| Theme | Folder |
| --- | --- |
| Shipped with h5ai-ng | `_h5ai/private/themes/bundled/<name>/` |
| Yours, installed from the zip | `_h5ai/private/themes/custom/<name>/` |
| Yours, in the Docker image | `/config/themes/<name>/` |

Put your own themes in the `custom` folder, or in `/config/themes` with Docker.
`bundled` is part of the application and is replaced on every upgrade.
When you replace `_h5ai` by hand, copy `private/themes/custom` over with your `options.json`.

A name starts with a lowercase letter or a digit, continues with lowercase letters, digits or `-`, and has at most 32 characters.
`light`, `dark` and names starting with `h5ai-` belong to h5ai-ng.
Theme folders and files must be real ones: symbolic links inside the themes folder are rejected.

h5ai-ng only reads your themes.
The user PHP runs as must be able to open their folders and read their files.

With Docker, `/config/themes` stays when you recreate the container and when a newer image replaces the application.
Each start of the container makes the `PUID` user and `PGID` group the owner of everything under `/config`, your themes included.
`/config/themes` itself must be a folder: if it is a file or a symbolic link, the container stops with an error.

Without Docker, PHP-FPM can read your themes from a folder outside `_h5ai`.
Add this line to the pool configuration and restart PHP-FPM:

```ini
env[H5AI_THEMES_PATH] = /absolute/path/to/themes
```

That folder then replaces `custom`: each theme goes in `/absolute/path/to/themes/<name>/`.

## Make a theme

```text
my-theme/
    theme.json
    icons/folder.svg    optional
    ui/search.svg       optional
```

`theme.json` is the only required file:

```json
{
    "format": 1,
    "colorScheme": "light",
    "colors": {
        "accent": "#6929c4"
    }
}
```

To try it, save this as `_h5ai/private/themes/custom/violet/theme.json` (Docker: `/config/themes/violet/theme.json`), set `"appearance": "violet"` and reload the page.

* The file is plain JSON, without comments.
* `format` is the number `1`.
* `colorScheme` is `"light"` or `"dark"`. It tells the browser how to draw its own controls and scrollbars.
  `"dark"` also changes two controls: the filter and search placeholders use `textSecondary`, and the folder tree draws the arrow of a folder whose subfolders are not read yet at half opacity instead of 0.3.
* `colors` is optional, so `format` and `colorScheme` alone make a valid theme. A value is `#rrggbb` or `#rrggbbaa`; the last two digits are the opacity.

One wrong value makes h5ai-ng ignore the whole theme.
A theme carries colors and images only, no CSS and no scripts.

### Start from `dark`

A copy of `dark` has all the colors and light icons, so you change only what you want different.

1. Copy it under a new name, here `my-dark`.
   No folder of that name may exist yet, or `cp` puts the copy inside it.

   Installed from the zip, in your web root:

   ```sh
   cp -R _h5ai/private/themes/bundled/dark _h5ai/private/themes/custom/my-dark
   ```

   With Docker, for a container named `h5ai`:

   ```sh
   docker exec h5ai cp -R /config/h5ai/_h5ai/private/themes/bundled/dark /config/themes/my-dark
   ```

   If you set `H5AI_THEMES_PATH`, copy into that folder instead of `custom`.

2. Change a color in `my-dark/theme.json`, for example `"canvas": "#000000"` for a black page.
   With Docker the file is under `themes` in the host folder you mounted at `/config`.
   The copy belongs to root until the container starts again, so you may need `sudo` to edit it.
3. Set `"appearance": "my-dark"`, reload the page and [check the theme](#check-a-theme).
   To try it without changing the site default, choose `my-dark` under **Theme** in the sidebar instead.

An upgrade does not change your copy.

### Colors

A color you leave out keeps its light value, whatever `colorScheme` says.
A dark theme therefore sets all of them; the easiest way is to [start from `dark`](#start-from-dark).

| Name | Paints | Light | `dark` |
| --- | --- | --- | --- |
| `canvas` | page, rows, tiles, text preview, table of the plain list | `#ffffff` | `#121212` |
| `panel` | top bar, sidebar, row hover, inputs, thumbnail well, context menu | `#fafafa` (the menu is white) | `#1e1e1e` |
| `text` | text | black at 87% | `#ffffffde` |
| `textSecondary` | hints, folder tree summaries, backlink, header of the plain list | black at 54% | `#ffffff99` |
| `textDisabled` | filter and search text while it is being applied | black at 26% | `#ffffff7a` |
| `accent` | links, hover text, focus ring, underline of the filter and search fields | `#176fcb` | `#64a8f0` |
| `accentFill` | selected items, selection badge, button | `#176fcb` | `#176fcb` |
| `onAccent` | text on `accentFill` | `#ffffff` | `#ffffff` |
| `linkHover` | hovered links in custom headers and footers and in the info page credit | `#212121` | `#ffffff` |
| `hoverWash` | hover fill of buttons and menu entries, drag selection | black at 3% (drag selection 10%) | `#ffffff0d` |
| `hairline` | borders of bars and panels | black at 5% | `#ffffff14` |
| `rule` | lines between rows and menu groups | black at 7% (plain list `#f0f0f0`, menu 8%) | `#ffffff1a` |
| `hairlineStrong` | drag selection border, pressed view, info and tree buttons, edge of the pressed theme choice | black at 15% (icon button fill 3%) | `#ffffff59` |
| `rangeTrack` | size slider track | `#e0e0e0` | `#424242` |
| `rangeThumb` | size slider handle | `#616161` | `#bdbdbd` |
| `ok` | passed checks on the info page | `#4caf50` | `#4caf50` |
| `error` | failed checks, messages of the plain list | `#f44336` | `#f44336` |
| `code` | inline code in the Markdown preview | `#008200` | `#81c784` |

The preview bar, the dimmed background behind a preview, shadows, links inside a text preview, highlighted source colors other than keywords and punctuation, and the QR code stay the same in every theme.
The QR code colors are `info.qrFill` and `info.qrBack` in `options.json`.
Text preview links are blue (`#2080ff`), so keep `canvas` dark or light enough to read them.

Check your colors for contrast: 4.5:1 for text, 3:1 for the focus ring.
White text sits on `accentFill`, unless you change `onAccent`.
File icons sit on `canvas`, `panel` and, for selected items, `accentFill`.

h5ai-ng does not check the contrast of a theme.
The example above changes only the accent, so selected rows keep the default blue, where the dark grey default icons reach about 1.5:1, as without a theme.
In a dark theme, also check the placeholders (`textSecondary` on `panel`, with `hoverWash` over it, 4.5:1) and the half-opacity tree arrow on `canvas` (3:1).
In `dark`, the placeholders measure 6.77:1 and 6.21:1 on a hovered field, and the arrow 3.73:1; this says nothing about other colors or icons.

### Icons

`icons/<type>.<svg|png|jpg>` replaces a file icon.
`<type>` is `file`, `folder`, `folder-page`, `folder-parent` or a type from `_h5ai/private/conf/types.json`, such as `txt` or `txt-md`.

* `types.json` lists the file name patterns of each type, such as `*.md` for `txt-md`. Matching ignores case, and a file that matches no pattern is a `file`.
* `folder` is a folder, `folder-page` a folder that shows its own index page, and `folder-parent` the entry that leads one folder up.

`ui/<name>.<svg|png|jpg>` replaces an interface icon.
The names are those of the files in `_h5ai/public/images/ui/`:

| Name | Shown on |
| --- | --- |
| `sidebar`, `back` | sidebar button, while the sidebar is closed and open |
| `crumb` | separator in the breadcrumb |
| `filter`, `search` | filter and search fields |
| `download` | download button |
| `sort` | sort mark in the column headers |
| `view-details`, `view-grid`, `view-icons` | view buttons |
| `tree-toggle`, `info-toggle` | folder tree and info panel buttons in the sidebar |
| `tree-indicator` | arrow in the folder tree |
| `selected` | badge of a selected item |
| `preview-prev`, `preview-next`, `preview-fullscreen`, `preview-no-fullscreen`, `preview-raw`, `preview-close` | arrows and bar of a preview |
| `spinner` | preview that is loading |

`preview-*` and `spinner` sit on dark surfaces and `selected` on `accentFill`.

The default file icons and the default interface icons for light surfaces are dark grey (`#555`).
On the colors of `dark` they reach about 2.5:1 on the page and 2.2:1 on the panel, below the 3:1 an icon needs.
A dark theme should therefore keep the `icons/` and `ui/` folders when you [start from `dark`](#start-from-dark).
The folder tree's half-opacity arrow is a special case: with the default `tree-indicator` it reaches only 1.49:1 on the page of `dark`.
An icon of the `view.theme` set keeps its own colors and is used in the order below, so check those and your own icons on `canvas`, `panel` and `accentFill`.

Other file names are ignored.
If one icon exists in several formats, SVG is used first, then PNG.

The base type is the part of a type name before the first `-`.
For a file of type `txt-md`, whose base type is `txt`, the first match wins:

1. your theme, `txt-md`
2. the `view.theme` icon set, `txt-md`
3. your theme, `txt`
4. the `view.theme` icon set, `txt`
5. the default icons, `txt-md`, then `txt`, then `file`

So your `txt` icon does not replace a `txt-md` icon of the `comity` set, and it does replace the `txt` icon of any set.
An interface icon your theme lacks is the default one.
The plain list without JavaScript uses your `file`, `folder` and `folder-parent` icons and its own images for the rest.

## Check a theme

The addresses below are on your server, under the path where `_h5ai` is served.

**Colors.**
Choose **Site default** under **Theme** in the sidebar, so that your own browser shows the theme in `options.json`.
Reload the page and view its source.
A valid theme adds a style sheet link that ends in `index.php?appearance=<name>`.
`/_h5ai/public/index.php?appearance=my-dark` shows the colors of `my-dark` in one line, whichever theme is selected; it starts like this:

```css
:root{color-scheme:dark;--h5ai-canvas:#000000;
```

With `"light"`, or without `appearance`, there is no link.
The address answers 404 for `light` and for a name that is not a valid theme.

**No link for your theme.**
Read the PHP error log.
It reports only the theme named in `options.json`, so name a theme there to learn why the sidebar does not offer it.
Where it is depends on your PHP setup; with Docker:

```sh
docker logs h5ai 2>&1 | grep -A3 -E 'appearance (ID|manifest|color|keys)'
```

| Message | Meaning |
| --- | --- |
| `invalid appearance ID` | The name in `options.json` breaks the [name rules](#where-themes-live). |
| `missing or invalid appearance manifest` | `theme.json` was not found or could not be read, a symbolic link is in the way, the JSON is invalid, or `format`, `colorScheme` or `colors` is wrong. |
| `invalid appearance color` | A color is not `#rrggbb` or `#rrggbbaa`; the lines below name it. |
| `ignored unknown appearance keys` | The theme is in use, but h5ai-ng skipped a key it does not know, such as a misspelled color name. |

**Icons.**
`/_h5ai/public/index.php?appearance=my-dark&icon=type:folder` shows the `icons/folder` of `my-dark`, and `&icon=ui:search` its `ui/search`.
A 404 means the theme is not valid or supplies no such icon: check the folder, the name, the extension, symbolic links and read permission.
The error log does not report this.

## Your own CSS

Style sheets in `resources.styles` load after the theme and win.
Colors written there for the light look stay light on a dark theme.
They can also set a theme color, for example `:root { --h5ai-accent: #6929c4; }`; the variable name is the color name in lowercase with dashes (`textSecondary` is `--h5ai-text-secondary`).

## Convert an old icon theme

A folder in `_h5ai/public/images/themes/` keeps working through `view.theme`.
It is part of the application, so an upgrade replaces it.
To keep it as a theme:

1. Create `custom/<name>/icons/` (Docker: `/config/themes/<name>/icons/`). The name follows the rules above, so `MyIcons` becomes `my-icons`.
2. Copy the images from the old folder into `icons/`.
3. Create `<name>/theme.json`:

   ```json
   {
       "format": 1,
       "colorScheme": "light"
   }
   ```

4. Set `view.appearance` to `<name>`.

## Icons in `dark`

The icons of `dark` are light grey copies of the default file icons and interface icons of h5ai, some of which are [Material Design icons](https://github.com/google/material-design-icons) (CC BY 4.0); the rest is under the [MIT license](https://github.com/awesometic/h5ai-ng/blob/main/LICENSE).
RPM, Rust and Markdown files get the plain archive or text icon, because their `comity` icons are too dark to see.

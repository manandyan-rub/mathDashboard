/**
 * Slide template engine — the single source of truth for drawing a slide.
 *
 * Used live in the browser (Post Studio, previews) AND on the server: the
 * PHP SlideRenderer inlines this file into the page headless Chrome
 * screenshots, so what you see while editing is exactly what is posted.
 * Keep it dependency-free (plain DOM APIs, no imports).
 *
 * Template syntax (compatible with cmsfly-postable layouts):
 *   :title  :body  :brand   text placeholders
 *   :number                 slide position in the carousel (01, 02, …)
 *   src=":image"            the slide photo
 *   src="asset:path.jpg"    a fixed layout image from public/layout-assets/
 *   {{image}} {{no-image}} {{body}} {{overlay}} {{no-overlay}}   blocks
 */

export const SLIDE_WIDTH = 468;
export const SLIDE_HEIGHT = 585;

export const TITLE_SIZES = [14, 16, 18, 20, 22, 24, 26, 28, 30, 32, 36, 40, 44, 48];
export const BODY_SIZES = [10, 11, 12, 13, 14, 15, 16, 17, 18, 20, 22, 24];
export const ZOOM_MIN = 100;
export const ZOOM_MAX = 250;

/** Default per-slide display options. */
export function defaultOptions() {
    return {
        overlay: null, // null = the layout's default (black-and-white photo)
        show_title: true,
        show_body: true,
        title_size: null, // null = the layout's size
        body_size: null,
        image_x: null, // null = the layout's object-position
        image_y: null,
        image_zoom: 100,
        brand: null, // null = the account's brand name
    };
}

/** Makes a text element editable in place (Post Studio, layout editor). */
function makeEditable(el, empty) {
    el.setAttribute('contenteditable', 'plaintext-only');
    el.setAttribute('spellcheck', 'false');
    el.style.setProperty('outline', 'none');
    el.style.setProperty('cursor', 'text');
    if (empty) el.style.setProperty('min-height', '1em');
}

function section(markup, name, show) {
    return markup.replace(new RegExp(`{{${name}}}([\\s\\S]*?){{\\/${name}}}`, 'g'), show ? '$1' : '');
}

function percent(value, fallback) {
    if (value == null || value === '') return fallback;
    const v = String(value).trim();
    if (v === 'left' || v === 'top') return 0;
    if (v === 'center') return 50;
    if (v === 'right' || v === 'bottom') return 100;
    const n = parseFloat(v);
    return Number.isFinite(n) ? n : fallback;
}

/** "center top" / "70% top" → [x, y] in percent. */
export function parseObjectPosition(value) {
    const [x, y = x] = String(value || '50% 50%').trim().split(/\s+/);
    return [percent(x, 50), percent(y, 50)];
}

/**
 * Renders a template with slide content to an HTML string.
 *
 * @param {string} template layout HTML
 * @param {object} data { title, body, brand, image, grayscale (layout default), options, editable }
 */
export function renderSlideHtml(template, data) {
    const o = { ...defaultOptions(), ...(data.options || {}) };
    const image = data.image || null;
    const overlay = o.overlay == null ? Boolean(data.grayscale) : Boolean(o.overlay);
    const body = o.show_body && data.body ? String(data.body) : null;
    const title = o.show_title ? String(data.title ?? '') : null;

    let markup = String(template || '');
    // Layout images: src="asset:chess/king.jpg" → /layout-assets/chess/king.jpg
    // (or a file:// path when the server draws the slide).
    const assetBase = String(data.assetBase ?? '/layout-assets').replace(/\/$/, '');
    markup = markup.replace(/\basset:([A-Za-z0-9_\-./]+)/g, (_, path) => `${assetBase}/${path.replace(/\.\.+/g, '.')}`);
    markup = section(markup, 'body', body !== null);
    markup = section(markup, 'image', Boolean(image));
    markup = section(markup, 'no-image', !image);
    markup = section(markup, 'overlay', Boolean(image) && overlay);
    markup = section(markup, 'no-overlay', Boolean(image) && !overlay);

    const root = document.createElement('template');
    root.innerHTML = markup;
    const content = root.content;

    // Text fields: the innermost element whose text is exactly :title / :body.
    for (const el of [...content.querySelectorAll('*')]) {
        if (el.childElementCount) continue;
        const field = el.textContent.trim();
        if (field !== ':title' && field !== ':body') continue;
        const name = field.slice(1);
        const value = name === 'title' ? title : body;
        if (value === null) {
            el.remove();
            continue;
        }
        el.dataset.field = name;
        const size = name === 'title' ? o.title_size : o.body_size;
        if (size) el.style.setProperty('font-size', `${size}px`);
        if (data.editable) makeEditable(el, !value);
    }

    if (!data.editable) {
        content.querySelectorAll('[contenteditable]').forEach((el) => el.removeAttribute('contenteditable'));
    }

    // Placeholders in text. Armenian "և" has no capital: uppercase titles use "եվ".
    // :brand becomes its own <span data-field="brand"> so it can be clicked and edited.
    const brand = o.brand != null && o.brand !== '' ? String(o.brand) : String(data.brand ?? '');
    const walker = document.createTreeWalker(content, NodeFilter.SHOW_TEXT);
    const textNodes = [];
    while (walker.nextNode()) textNodes.push(walker.currentNode);

    for (const node of textNodes) {
        const text = node.textContent;
        if (!/:(brand|title|body|number)/.test(text)) continue;

        if (text.includes(':brand')) {
            const fragment = document.createDocumentFragment();
            text.split(':brand').forEach((part, i, parts) => {
                if (part) fragment.append(document.createTextNode(part));
                if (i < parts.length - 1) {
                    const span = document.createElement('span');
                    span.dataset.field = 'brand';
                    span.textContent = brand;
                    if (data.editable) makeEditable(span, !brand);
                    fragment.append(span);
                }
            });
            node.replaceWith(fragment);
            continue;
        }

        const upper = node.parentElement?.closest('[style*="text-transform"]')?.style.textTransform === 'uppercase';
        node.textContent = text.replace(/:(title|body|number)/g, (_, f) => {
            // :number is the slide's position in the carousel: 01, 02, …
            if (f === 'number') return data.number ? String(data.number).padStart(2, '0') : '';
            const v = f === 'title' ? String(title ?? '') : String(body ?? '');
            return f === 'title' && upper ? v.replace(/և/g, 'եվ') : v;
        });
    }

    // Photos: wrap in a frame so the photo can be panned and zoomed inside it.
    [...content.querySelectorAll('img[src=":image"]')].forEach((img, index) => {
        const frame = document.createElement('div');
        frame.style.cssText = img.style.cssText;
        frame.style.overflow = 'hidden';
        if (!frame.style.position || frame.style.position === 'static') frame.style.position = 'relative';
        frame.style.removeProperty('object-fit');
        frame.style.removeProperty('object-position');
        frame.dataset.imageFrame = String(index);

        const [baseX, baseY] = parseObjectPosition(img.style.objectPosition);
        const x = o.image_x ?? baseX;
        const y = o.image_y ?? baseY;
        const zoom = Math.min(ZOOM_MAX, Math.max(ZOOM_MIN, Number(o.image_zoom) || 100)) / 100;

        const photo = document.createElement('img');
        photo.src = image;
        photo.alt = '';
        photo.draggable = false;
        photo.referrerPolicy = 'no-referrer';
        photo.dataset.slideImage = String(index);
        photo.style.cssText = [
            'position:absolute',
            'inset:0',
            'width:100%',
            'height:100%',
            'max-width:none',
            'object-fit:cover',
            `object-position:${x}% ${y}%`,
            `transform:scale(${zoom})`,
            `transform-origin:${x}% ${y}%`,
            'user-select:none',
            data.editable ? 'cursor:grab' : '',
        ].filter(Boolean).join(';');

        frame.append(photo);
        img.replaceWith(frame);
    });

    return root.innerHTML;
}

/** True when the layout has a second text (body) field. */
export function usesBody(template) {
    return String(template || '').includes(':body');
}

/** True when the layout shows a photo. */
export function usesImage(template) {
    return String(template || '').includes(':image');
}

/**
 * The text typed into an editable field. Not innerText: that returns the text
 * as displayed, so CSS text-transform (uppercase titles) would leak into it.
 */
export function fieldText(el) {
    const copy = el.cloneNode(true);
    copy.querySelectorAll('br').forEach((br) => br.replaceWith('\n'));
    copy.querySelectorAll('div, p').forEach((block) => block.prepend('\n'));
    return copy.textContent.replace(/ /g, ' ').replace(/\n{3,}/g, '\n\n').trim();
}

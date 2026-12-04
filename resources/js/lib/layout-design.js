/**
 * Visual layout designs.
 *
 * A design is a list of layers (texts, the article photo, shapes, uploaded
 * images) placed on the 468×585 slide. The visual editor edits the design;
 * compileDesign() turns it into a normal layout template (HTML with :title,
 * :body, :brand, :number, src=":image" and {{…}} blocks), so slide-engine.js
 * draws it exactly like hand-written layouts — in the Studio and on the server.
 *
 * Every layer's root element carries data-layer="<id>", which the editor uses
 * to find it on the canvas. It has no effect on rendering.
 */

import { SLIDE_HEIGHT, SLIDE_WIDTH } from '@/lib/slide-engine';

export const DESIGN_VERSION = 1;
export const MARKER = '<!-- layout-editor:v1 -->';
export const FONT_STACK = "'Google Sans',Arial,Helvetica,sans-serif";

export const TEXT_FIELDS = {
    title: { label: 'Title', placeholder: ':title', hint: 'The headline of each post.' },
    body: { label: 'Text', placeholder: ':body', hint: 'The second text. Disappears when a post has none.' },
    brand: { label: 'Brand', placeholder: ':brand', hint: 'The account name.' },
    number: { label: 'Slide number', placeholder: ':number', hint: '01, 02, … in carousels.' },
    static: { label: 'Fixed text', placeholder: null, hint: 'The same on every post. :brand inside it becomes the account name.' },
};

export const SHOW_OPTIONS = [
    { value: 'always', label: 'Always' },
    { value: 'image', label: 'Only when the post has a photo' },
    { value: 'no-image', label: 'Only when the post has no photo' },
];

let counter = 0;
export function newId() {
    counter += 1;
    return `l${Date.now().toString(36)}${counter.toString(36)}${Math.random().toString(36).slice(2, 5)}`;
}

// ---------------------------------------------------------------- colors

/** "#rrggbb", "#rgb", "rgb()", "rgba()" or "transparent" → {hex, a}. */
export function parseColor(value) {
    const v = String(value ?? '').trim().toLowerCase();
    if (!v || v === 'transparent') return { hex: '#000000', a: 0 };
    let m = v.match(/^#([0-9a-f]{3})$/);
    if (m) return { hex: `#${[...m[1]].map((c) => c + c).join('')}`, a: 1 };
    m = v.match(/^#([0-9a-f]{6})([0-9a-f]{2})?$/);
    if (m) return { hex: `#${m[1]}`, a: m[2] ? Math.round((parseInt(m[2], 16) / 255) * 100) / 100 : 1 };
    m = v.match(/^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)(?:[\s,/]+([\d.]+%?))?\s*\)$/);
    if (m) {
        const hex = `#${[m[1], m[2], m[3]].map((n) => Math.min(255, +n).toString(16).padStart(2, '0')).join('')}`;
        let a = m[4] == null ? 1 : m[4].endsWith('%') ? parseFloat(m[4]) / 100 : parseFloat(m[4]);
        return { hex, a: Math.max(0, Math.min(1, a)) };
    }
    return { hex: '#000000', a: 1 };
}

export function formatColor(hex, a = 1) {
    const { hex: h } = parseColor(hex);
    const alpha = Math.round(Math.max(0, Math.min(1, Number(a))) * 100) / 100;
    if (alpha >= 1) return h;
    const n = parseInt(h.slice(1), 16);
    return `rgba(${(n >> 16) & 255},${(n >> 8) & 255},${n & 255},${alpha})`;
}

/** A color safe to put inside a style attribute. */
function color(value, fallback = 'transparent') {
    const { hex, a } = parseColor(value || fallback);
    return a === 0 ? 'transparent' : formatColor(hex, a);
}

/** Solid color or linear gradient → CSS background value. */
export function fillCss(fill) {
    if (!fill) return 'transparent';
    if (fill.type === 'gradient') {
        const angle = Math.round(Number(fill.angle) || 0);
        const stop = (c, p) => `${color(c)} ${Math.round(Number(p) || 0)}%`;
        return `linear-gradient(${angle}deg,${stop(fill.from, fill.fromStop ?? 0)},${stop(fill.to, fill.toStop ?? 100)})`;
    }
    return color(fill.color);
}

// ---------------------------------------------------------------- layers

const num = (v, d = 0) => {
    const n = Number(v);
    return Number.isFinite(n) ? n : d;
};
const px = (v) => `${Math.round(num(v) * 10) / 10}px`;

export function escapeHtml(text) {
    return String(text ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
}

function style(rules) {
    return Object.entries(rules)
        .filter(([, v]) => v !== null && v !== undefined && v !== false && v !== '')
        .map(([k, v]) => `${k}:${v}`)
        .join(';');
}

function boxRules(layer) {
    const rotate = num(layer.rotate);
    const opacity = num(layer.opacity, 1);
    return {
        position: 'absolute',
        left: px(layer.x),
        top: px(layer.y),
        width: px(Math.max(1, num(layer.w, 1))),
        height: px(Math.max(1, num(layer.h, 1))),
        'box-sizing': 'border-box',
        transform: rotate ? `rotate(${Math.round(rotate * 10) / 10}deg)` : null,
        opacity: opacity < 1 ? Math.max(0, Math.round(opacity * 100) / 100) : null,
    };
}

function textLayer(layer) {
    const placeholder = TEXT_FIELDS[layer.field]?.placeholder;
    const content = placeholder ?? escapeHtml(layer.text || ' ');
    const valign = { top: 'flex-start', middle: 'center', bottom: 'flex-end' }[layer.valign] ?? 'flex-start';
    const shadow = layer.shadow ? '0 2px 12px rgba(0,0,0,.55)' : null;

    const outer = style({
        ...boxRules(layer),
        display: 'flex',
        'flex-direction': 'column',
        'justify-content': valign,
        padding: num(layer.padding) ? px(layer.padding) : null,
        background: layer.bg && parseColor(layer.bg).a > 0 ? color(layer.bg) : null,
        'border-radius': num(layer.radius) ? px(layer.radius) : null,
    });

    const inner = style({
        margin: '0',
        'font-family': FONT_STACK,
        'font-size': px(Math.max(4, num(layer.fontSize, 24))),
        'font-weight': String(Math.round(num(layer.fontWeight, 700))),
        'font-style': layer.italic ? 'italic' : null,
        color: color(layer.color, '#ffffff'),
        'text-align': ['left', 'center', 'right'].includes(layer.align) ? layer.align : 'left',
        'line-height': String(Math.round(num(layer.lineHeight, 1.2) * 100) / 100),
        'letter-spacing': num(layer.letterSpacing) ? `${Math.round(num(layer.letterSpacing) * 1000) / 1000}em` : null,
        'text-transform': layer.uppercase ? 'uppercase' : null,
        'text-shadow': shadow,
        'white-space': 'pre-line',
        'overflow-wrap': 'anywhere',
    });

    const text = layer.highlight && parseColor(layer.highlight).a > 0
        ? `<span style="${style({
            background: color(layer.highlight),
            padding: '.06em .32em',
            'border-radius': px(num(layer.highlightRadius, 6)),
            'box-decoration-break': 'clone',
            '-webkit-box-decoration-break': 'clone',
        })}">${content}</span>`
        : content;

    return `<div data-layer="${layer.id}" style="${outer}"><div dir="auto" style="${inner}">${text}</div></div>`;
}

function imageLayer(layer) {
    const radius = num(layer.radius) ? px(layer.radius) : null;
    const pos = `${Math.round(num(layer.posX, 50))}% ${Math.round(num(layer.posY, 50))}%`;
    const img = (filter) =>
        `<img src=":image" alt="" style="${style({
            position: 'absolute',
            inset: '0',
            width: '100%',
            height: '100%',
            'object-fit': 'cover',
            'object-position': pos,
            filter,
        })}">`;
    const bw = `grayscale(1) contrast(${Math.round(num(layer.contrast, 1.1) * 100) / 100})`;
    const box = style({ ...boxRules(layer), overflow: 'hidden', 'border-radius': radius });

    const photo = `{{image}}<div data-layer="${layer.id}" style="${box}">{{overlay}}${img(bw)}{{/overlay}}{{no-overlay}}${img(null)}{{/no-overlay}}</div>{{/image}}`;
    const fallback = layer.fallback && parseColor(layer.fallback).a > 0
        ? `{{no-image}}<div data-layer="${layer.id}" style="${style({ ...boxRules(layer), background: color(layer.fallback), 'border-radius': radius })}"></div>{{/no-image}}`
        : '';

    return photo + fallback;
}

function shapeLayer(layer) {
    const border = num(layer.borderWidth) > 0 ? `${px(layer.borderWidth)} solid ${color(layer.borderColor, '#ffffff')}` : null;
    return `<div data-layer="${layer.id}" style="${style({
        ...boxRules(layer),
        background: fillCss(layer.fill),
        border,
        'border-radius': layer.shape === 'ellipse' ? '50%' : num(layer.radius) ? px(layer.radius) : null,
    })}"></div>`;
}

function assetLayer(layer) {
    const src = String(layer.src || '');
    // Only images uploaded to the app (asset:…) — the server draws slides offline.
    if (!/^asset:[A-Za-z0-9_\-./]+$/.test(src)) return '';
    return `<div data-layer="${layer.id}" style="${style({ ...boxRules(layer), overflow: 'hidden', 'border-radius': num(layer.radius) ? px(layer.radius) : null })}"><img src="${src}" alt="" style="${style({
        width: '100%',
        height: '100%',
        display: 'block',
        'object-fit': layer.fit === 'cover' ? 'cover' : 'contain',
        filter: layer.grayscale ? 'grayscale(1)' : null,
    })}"></div>`;
}

function wrapShow(html, show) {
    if (show === 'image') return `{{image}}${html}{{/image}}`;
    if (show === 'no-image') return `{{no-image}}${html}{{/no-image}}`;
    return html;
}

export function compileLayer(layer) {
    if (layer.type === 'image') return imageLayer(layer);

    let html = '';
    if (layer.type === 'text') html = textLayer(layer);
    else if (layer.type === 'shape') html = shapeLayer(layer);
    else if (layer.type === 'asset') html = assetLayer(layer);
    if (!html) return '';

    if (layer.type === 'text' && layer.field === 'body') html = `{{body}}${html}{{/body}}`;
    return wrapShow(html, layer.show);
}

/** Design → layout template (HTML). */
export function compileDesign(design) {
    const layers = (design?.layers ?? []).filter((l) => !l.hidden).map(compileLayer).filter(Boolean);
    const root = style({
        position: 'relative',
        width: '100%',
        height: '100%',
        overflow: 'hidden',
        'box-sizing': 'border-box',
        background: fillCss(design?.background ?? { type: 'solid', color: '#111111' }),
        color: '#ffffff',
        'font-family': FONT_STACK,
    });
    return `${MARKER}\n<div style="${root}">\n${layers.map((l) => `  ${l}`).join('\n')}\n</div>`;
}

// ---------------------------------------------------------------- new layers

const center = (w, h) => ({ x: Math.round((SLIDE_WIDTH - w) / 2), y: Math.round((SLIDE_HEIGHT - h) / 2) });

export function makeLayer(kind) {
    const base = { id: newId(), rotate: 0, opacity: 1, show: 'always', hidden: false, locked: false };
    const text = {
        type: 'text',
        color: '#ffffff',
        fontWeight: 700,
        align: 'left',
        valign: 'top',
        lineHeight: 1.2,
        letterSpacing: 0,
        uppercase: false,
        italic: false,
        shadow: false,
        highlight: null,
        highlightRadius: 6,
        bg: null,
        padding: 0,
        radius: 0,
    };

    switch (kind) {
        case 'title':
            return { ...base, ...text, name: 'Title', field: 'title', x: 24, y: 400, w: 420, h: 120, fontSize: 30, valign: 'bottom', lineHeight: 1.15 };
        case 'body':
            return { ...base, ...text, name: 'Text', field: 'body', x: 24, y: 528, w: 420, h: 40, fontSize: 14, fontWeight: 400, lineHeight: 1.4, color: 'rgba(255,255,255,0.85)' };
        case 'brand':
            return { ...base, ...text, name: 'Brand', field: 'brand', x: 24, y: 20, w: 200, h: 22, fontSize: 12, letterSpacing: 0.12, uppercase: true };
        case 'number':
            return { ...base, ...text, name: 'Slide number', field: 'number', x: 384, y: 20, w: 60, h: 22, fontSize: 12, align: 'right' };
        case 'static':
            return { ...base, ...text, name: 'Fixed text', field: 'static', text: 'Your text', x: 24, y: 60, w: 220, h: 32, fontSize: 18 };
        case 'image':
            return { ...base, type: 'image', name: 'Photo', show: 'image', x: 0, y: 0, w: SLIDE_WIDTH, h: SLIDE_HEIGHT, radius: 0, posX: 50, posY: 50, contrast: 1.1, fallback: '#27272a' };
        case 'rect':
            return { ...base, type: 'shape', name: 'Rectangle', shape: 'rect', ...center(160, 100), w: 160, h: 100, radius: 0, fill: { type: 'solid', color: '#d4ff00' }, borderWidth: 0, borderColor: '#ffffff' };
        case 'ellipse':
            return { ...base, type: 'shape', name: 'Circle', shape: 'ellipse', ...center(120, 120), w: 120, h: 120, fill: { type: 'solid', color: '#d4ff00' }, borderWidth: 0, borderColor: '#ffffff' };
        case 'line':
            return { ...base, type: 'shape', name: 'Line', shape: 'rect', x: 24, y: 380, w: 64, h: 4, radius: 2, fill: { type: 'solid', color: '#d4ff00' }, borderWidth: 0, borderColor: '#ffffff' };
        case 'shade':
            return {
                ...base,
                type: 'shape',
                name: 'Shade',
                shape: 'rect',
                x: 0,
                y: 0,
                w: SLIDE_WIDTH,
                h: SLIDE_HEIGHT,
                radius: 0,
                fill: { type: 'gradient', angle: 0, from: 'rgba(0,0,0,0.92)', fromStop: 0, to: 'rgba(0,0,0,0)', toStop: 62 },
                borderWidth: 0,
                borderColor: '#ffffff',
            };
        case 'asset':
            return { ...base, type: 'asset', name: 'Image', src: '', fit: 'contain', grayscale: false, radius: 0, ...center(120, 120), w: 120, h: 120 };
        default:
            throw new Error(`Unknown layer kind: ${kind}`);
    }
}

export function layerIcon(layer) {
    if (layer.type === 'text') return layer.field;
    if (layer.type === 'shape') return layer.shape === 'ellipse' ? 'ellipse' : 'rect';
    return layer.type;
}

// ---------------------------------------------------------------- presets

const with_ = (kind, props) => ({ ...makeLayer(kind), ...props });

/** Starting points for a new design. */
export const PRESETS = [
    {
        key: 'photo-bottom',
        name: 'Photo, headline at the bottom',
        description: 'Full photo, dark shade, big title and text at the bottom. Text-only version when there is no photo.',
        make: () => ({
            background: { type: 'gradient', angle: 160, from: '#1f2a10', to: '#050505' },
            layers: [
                with_('image', { fallback: null }),
                with_('shade', { show: 'image' }),
                with_('brand', {}),
                with_('number', {}),
                with_('line', { y: 352, show: 'always' }),
                with_('title', { y: 366, h: 150, fontSize: 30, uppercase: true }),
                with_('body', { y: 524, h: 44 }),
            ],
        }),
    },
    {
        key: 'text-cover',
        name: 'Text-only cover',
        description: 'No photo: a bold colored background and a big headline. Good for original covers.',
        make: () => ({
            background: { type: 'gradient', angle: 150, from: '#18181b', to: '#000000' },
            layers: [
                with_('ellipse', { x: 268, y: -90, w: 300, h: 300, fill: { type: 'solid', color: 'rgba(212,255,0,0.14)' } }),
                with_('brand', { y: 28 }),
                with_('title', { x: 28, y: 150, w: 412, h: 260, fontSize: 40, valign: 'middle', lineHeight: 1.08, uppercase: true }),
                with_('line', { x: 28, y: 430, w: 80, h: 6, radius: 3 }),
                with_('body', { x: 28, y: 452, w: 380, h: 90, fontSize: 16 }),
                with_('number', { y: 548, x: 380 }),
            ],
        }),
    },
    {
        key: 'split',
        name: 'Photo on top, text below',
        description: 'Photo in the top half, a light text panel below.',
        make: () => ({
            background: { type: 'solid', color: '#f4f4f5' },
            layers: [
                with_('image', { h: 300, fallback: '#d4d4d8' }),
                with_('brand', { x: 24, y: 318, color: '#52525b' }),
                with_('title', { x: 24, y: 344, h: 130, fontSize: 26, color: '#09090b', valign: 'top' }),
                with_('body', { x: 24, y: 480, h: 84, color: '#3f3f46', fontSize: 14 }),
                with_('number', { x: 384, y: 318, color: '#a1a1aa' }),
            ],
        }),
    },
    {
        key: 'highlight',
        name: 'Highlighted headline',
        description: 'Photo with a headline on colored bars, like breaking-news cards.',
        make: () => ({
            background: { type: 'solid', color: '#050505' },
            layers: [
                with_('image', {}),
                with_('shade', { fill: { type: 'gradient', angle: 0, from: 'rgba(0,0,0,0.85)', fromStop: 0, to: 'rgba(0,0,0,0)', toStop: 55 } }),
                with_('brand', { bg: 'rgba(0,0,0,0.4)', padding: 6, radius: 999, w: 150, h: 26, valign: 'middle', align: 'center' }),
                with_('title', { x: 22, y: 380, w: 424, h: 170, fontSize: 26, color: '#080808', highlight: '#d4ff00', lineHeight: 1.35, uppercase: true }),
            ],
        }),
    },
    {
        key: 'quote',
        name: 'Quote card',
        description: 'A quote in large type with a big quotation mark. Put the quote in the title.',
        make: () => ({
            background: { type: 'solid', color: '#0b0b0f' },
            layers: [
                with_('static', { name: 'Quote mark', text: '“', x: 24, y: 40, w: 120, h: 120, fontSize: 140, color: '#d4ff00', lineHeight: 1 }),
                with_('title', { x: 32, y: 150, w: 404, h: 260, fontSize: 28, fontWeight: 600, valign: 'top', italic: false, lineHeight: 1.3 }),
                with_('line', { x: 32, y: 438, w: 40, h: 3 }),
                with_('body', { x: 32, y: 452, w: 404, h: 60, fontSize: 15, color: 'rgba(255,255,255,0.7)' }),
                with_('brand', { x: 32, y: 548 }),
            ],
        }),
    },
    {
        key: 'blank',
        name: 'Blank',
        description: 'An empty slide.',
        make: () => ({ background: { type: 'solid', color: '#111111' }, layers: [] }),
    },
];

export function newDesign(presetKey = 'photo-bottom') {
    const preset = PRESETS.find((p) => p.key === presetKey) ?? PRESETS[0];
    return { version: DESIGN_VERSION, width: SLIDE_WIDTH, height: SLIDE_HEIGHT, ...preset.make() };
}

/** Deep copy (designs are plain JSON). */
export function cloneDesign(design) {
    return JSON.parse(JSON.stringify(design));
}

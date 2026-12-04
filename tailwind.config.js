import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/*
 * Dark theme. The pages use ordinary light-theme class names (bg-white,
 * text-zinc-900, bg-rose-50 …); every colour they use is read from a CSS
 * variable in resources/css/theme.css, where the scales are remapped for a
 * dark background (white = card surface, zinc-900 = main text, rose-50 =
 * a dark rose tint …). Opacity modifiers like bg-zinc-900/80 keep working.
 * On photos and video use `snow` for real white text (black stays black).
 */
const v = (name) => `rgb(var(--${name}) / <alpha-value>)`;
const scale = (name) => Object.fromEntries([50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950].map((s) => [s, v(`${name}-${s}`)]));

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Geist', 'Inter', ...defaultTheme.fontFamily.sans],
                display: ['Geist', 'Inter', ...defaultTheme.fontFamily.sans],
                mono: ['"Geist Mono"', ...defaultTheme.fontFamily.mono],
            },
            colors: {
                white: v('white'),
                // Real black and white, for things that sit on photos and video.
                black: '#000',
                snow: '#fff',
                canvas: v('canvas'),
                zinc: scale('zinc'),
                rose: scale('rose'),
                emerald: scale('emerald'),
                violet: scale('violet'),
                sky: scale('sky'),
                amber: scale('amber'),
                red: scale('red'),
                green: scale('green'),
                blue: scale('blue'),
                brand: scale('brand'),
            },
            ringOffsetColor: {
                DEFAULT: v('canvas'),
            },
            boxShadow: {
                '2xs': '0 1px 0 0 rgb(255 255 255 / 0.03) inset, 0 1px 2px 0 rgb(0 0 0 / 0.4)',
                xs: '0 1px 2px 0 rgb(0 0 0 / 0.5)',
                glow: '0 0 0 1px rgb(var(--brand-500) / 0.4), 0 8px 24px -8px rgb(var(--brand-500) / 0.55)',
            },
        },
    },

    plugins: [forms],
};

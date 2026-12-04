/**
 * The networks posts can go to, with how the app shows them. Keep in step
 * with app/Services/Social/Platforms.php.
 */
export const PLATFORMS = {
    instagram: { label: 'Instagram', video: true, videoLabel: 'Instagram Reel', delete: true, tone: 'border-rose-200/70 bg-rose-50 text-rose-600', text: 'text-rose-600', selected: 'border-rose-500 bg-rose-50/60' },
    tiktok: { label: 'TikTok', video: true, videoLabel: 'TikTok video', delete: false, tone: 'border-zinc-200 bg-zinc-100 text-zinc-900', text: 'text-zinc-900', selected: 'border-zinc-900 bg-zinc-100' },
    facebook: { label: 'Facebook', video: true, videoLabel: 'Facebook video', delete: true, tone: 'border-blue-200/70 bg-blue-50 text-blue-600', text: 'text-blue-600', selected: 'border-blue-500 bg-blue-50/60' },
    threads: { label: 'Threads', video: true, videoLabel: 'Threads video', delete: true, tone: 'border-zinc-300 bg-white text-zinc-950', text: 'text-zinc-950', selected: 'border-zinc-900 bg-zinc-50', limit: '500 characters, one hashtag' },
    telegram: { label: 'Telegram', video: true, videoLabel: 'Telegram video', delete: true, tone: 'border-sky-200/70 bg-sky-50 text-sky-600', text: 'text-sky-600', selected: 'border-sky-500 bg-sky-50/60', limit: '1024 characters under photos' },
    bluesky: { label: 'Bluesky', video: false, videoLabel: 'Bluesky', delete: true, tone: 'border-blue-200/70 bg-blue-50 text-blue-500', text: 'text-blue-500', selected: 'border-blue-400 bg-blue-50/60', limit: '300 characters, 4 images' },
    x: { label: 'X', video: true, videoLabel: 'X video', delete: true, tone: 'border-zinc-300 bg-zinc-950 text-white', text: 'text-zinc-950', selected: 'border-zinc-900 bg-zinc-100', limit: '280 characters, 4 images' },
};

export const platform = (key) => PLATFORMS[key] ?? PLATFORMS.instagram;
export const platformLabel = (key) => platform(key).label;

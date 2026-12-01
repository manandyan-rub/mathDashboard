<?php

namespace Database\Seeders;

use App\Models\Layout;
use Illuminate\Database\Seeder;

/**
 * The sports layouts from cmsfly-playground (SportPostableLayoutSeeder),
 * unchanged, so posts look the same as in the CMS.
 */
class SportLayoutSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->layouts() as $layout) {
            Layout::query()->updateOrCreate(
                ['slug' => $layout['slug']],
                [
                    'name' => $layout['title'],
                    'description' => $layout['description'],
                    'template' => $layout['slide'],
                ],
            );
        }
    }

    private function layouts(): array
    {
        return [
            [
                'slug' => 'sport-pulse-cover',
                'title' => 'Sport Pulse Cover',
                'description' => 'Use only for the first sports carousel slide. A full-bleed action photo with a short, punchy highlighted headline for a big match moment, goal, transfer, or viral sports story.',
                'properties' => [
                    'fields' => ['image', 'title'],
                    'themes' => ['sports', 'football', 'cover', 'viral', 'highlight', 'social', 'bold', 'lime', 'black', 'white'],
                ],
                'slide' => <<<'HTML'
<div style="position:relative;width:100%;height:100%;overflow:hidden;box-sizing:border-box;background:#050505;color:#fff;font-family:'Google Sans',Arial,Helvetica,sans-serif">
    {{no-image}}<div style="position:absolute;inset:0;background:radial-gradient(circle at 70% 26%,#2f3a12 0,#111 46%,#050505 100%)"></div>{{/no-image}}
    {{image}}
        {{no-overlay}}
            <img src=":image" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:center top;">
        {{/no-overlay}}
        {{overlay}}
            <img src=":image" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:center top;filter:grayscale(.7) contrast(1.15)">
        {{/overlay}}
    {{/image}}
    <div style="position:absolute;inset:0;background:linear-gradient(to top,rgba(0,0,0,.94) 0,rgba(0,0,0,.5) 36%,rgba(0,0,0,0) 64%),linear-gradient(to bottom,rgba(0,0,0,.45),rgba(0,0,0,0) 22%)"></div>
    <div style="position:absolute;left:18px;top:16px;z-index:20;display:flex;align-items:center;gap:8px;padding:6px 12px 6px 9px;border-radius:999px;background:rgba(0,0,0,.32);border:1px solid rgba(255,255,255,.16);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;white-space:nowrap">
        <span style="width:9px;height:9px;border-radius:50%;background:#d4ff00"></span>
        :brand
    </div>
    <div style="position:absolute;left:22px;right:22px;bottom:30px" dir="auto">
        <h2 style="margin:0;font-size:24px;font-weight:700;line-height:1.24;letter-spacing:-.01em;text-transform:uppercase"><span style="padding:1px 9px;border-radius:8px;background:#d4ff00;color:#080808;box-decoration-break:clone;-webkit-box-decoration-break:clone" contenteditable="true">:title</span></h2>
    </div>
</div>
HTML,
            ],
            [
                'slug' => 'sport-pulse-headline',
                'title' => 'Sport Pulse Headline',
                'description' => 'Use for a sports news update that needs a clear headline and one or two short sentences of context under a strong photo: injuries, lineups, signings, rumours, or post-match reactions.',
                'properties' => [
                    'fields' => ['image', 'title', 'body'],
                    'themes' => ['sports', 'football', 'news', 'update', 'headline', 'social', 'clean', 'lime', 'black', 'white'],
                ],
                'slide' => <<<'HTML'
<div style="position:relative;width:100%;height:100%;overflow:hidden;box-sizing:border-box;background:#fafaf7;color:#080808;font-family:'Google Sans',Arial,Helvetica,sans-serif">
    <div style="position:absolute;inset:0;display:flex;flex-direction:column">
        <div style="position:relative;flex:1;min-height:0;overflow:hidden">
            {{no-image}}<div style="position:absolute;inset:0;background:linear-gradient(145deg,#3c3c3c,#0c0c0c)"></div>{{/no-image}}
            {{image}}
                {{no-overlay}}
                    <img src=":image" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:center top;">
                {{/no-overlay}}
                {{overlay}}
                    <img src=":image" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:center top;filter:grayscale(.7) contrast(1.15)">
                {{/overlay}}
            {{/image}}
            <div style="position:absolute;inset:0;background:linear-gradient(to bottom,rgba(0,0,0,.4),rgba(0,0,0,0) 26%)"></div>
        </div>
        <div style="position:relative;flex-shrink:0;margin-top:-26px;padding:22px 24px 28px;border-radius:26px 26px 0 0;background:#fafaf7" dir="auto">
            <div style="width:48px;height:6px;margin-bottom:14px;border-radius:3px;background:#d4ff00"></div>
            <h2 style="margin:0;font-size:21px;font-weight:700;line-height:1.06;letter-spacing:-.01em;text-transform:uppercase" contenteditable="true">:title</h2>
            {{body}}<p style="margin:12px 0 0;font-size:14px;font-weight:600;line-height:1.5;color:#3d3d3d;white-space:pre-line" contenteditable="true">:body</p>{{/body}}
        </div>
    </div>
    <div style="position:absolute;left:18px;top:16px;z-index:20;display:flex;align-items:center;gap:8px;padding:6px 12px 6px 9px;border-radius:999px;background:rgba(0,0,0,.32);border:1px solid rgba(255,255,255,.16);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);color:#fff;font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;white-space:nowrap">
        <span style="width:9px;height:9px;border-radius:50%;background:#d4ff00"></span>
        :brand
    </div>
</div>
HTML,
            ],
            [
                'slug' => 'sport-pulse-quote',
                'title' => 'Sport Pulse Quote',
                'description' => 'Use only for a direct, verified quotation from a player, coach, or official. Put the exact quote in the body and the speaker name in the title.',
                'properties' => [
                    'fields' => ['image', 'title', 'body'],
                    'themes' => ['sports', 'football', 'quote', 'interview', 'press-conference', 'reaction', 'social', 'lime', 'black', 'white'],
                ],
                'slide' => <<<'HTML'
<div style="position:relative;width:100%;height:100%;overflow:hidden;box-sizing:border-box;background:#050505;color:#fff;font-family:'Google Sans',Arial,Helvetica,sans-serif">
    {{no-image}}<div style="position:absolute;inset:0;background:linear-gradient(155deg,#262626,#050505)"></div>{{/no-image}}
    {{image}}
        {{no-overlay}}
            <img src=":image" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:70% top;">
        {{/no-overlay}}
        {{overlay}}
            <img src=":image" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:70% top;filter:grayscale(1) contrast(1.15)">
        {{/overlay}}
    {{/image}}
    <div style="position:absolute;inset:0;background:linear-gradient(to top,rgba(0,0,0,.95) 0,rgba(0,0,0,.72) 48%,rgba(0,0,0,.1) 78%)"></div>
    <div style="position:absolute;left:18px;top:16px;z-index:20;display:flex;align-items:center;gap:8px;padding:6px 12px 6px 9px;border-radius:999px;background:rgba(0,0,0,.32);border:1px solid rgba(255,255,255,.16);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;white-space:nowrap">
        <span style="width:9px;height:9px;border-radius:50%;background:#d4ff00"></span>
        :brand
    </div>
    <div style="position:absolute;left:18px;right:18px;bottom:18px;padding:18px 22px 22px;border-radius:24px;background:rgba(10,10,10,.42);border:1px solid rgba(255,255,255,.14);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);" dir="auto">
        <div style="height:24px;margin-bottom:6px;font-size:32px;font-weight:700;line-height:1;color:#d4ff00">&ldquo;</div>
        {{body}}<blockquote style="margin:0 0 18px;font-size:23px;font-weight:700;line-height:1.28;white-space:pre-line" contenteditable="true">:body</blockquote>{{/body}}
        <div style="display:flex;align-items:center;gap:10px">
            <span style="width:28px;height:3px;flex-shrink:0;border-radius:2px;background:#d4ff00"></span>
            <strong style="font-size:13px;font-weight:700;letter-spacing:.06em;color:#d4ff00;text-transform:uppercase" contenteditable="true">:title</strong>
        </div>
    </div>
</div>
HTML,
            ],
            [
                'slug' => 'sport-pulse-score',
                'title' => 'Sport Pulse Score',
                'description' => 'Use when a final or live score is the main fact. Put only the score with team names or abbreviations in the title, for example "ARS 2-1 CHE", and the scorers or match context in the body.',
                'properties' => [
                    'fields' => ['image', 'title', 'body'],
                    'themes' => ['sports', 'football', 'score', 'result', 'full-time', 'match', 'social', 'lime', 'black', 'white'],
                ],
                'slide' => <<<'HTML'
<div style="position:relative;width:100%;height:100%;overflow:hidden;box-sizing:border-box;background:#050505;color:#fff;font-family:'Google Sans',Arial,Helvetica,sans-serif">
    {{no-image}}<div style="position:absolute;inset:0;background:radial-gradient(circle at 50% 30%,#2f3a12 0,#101010 52%,#050505 100%)"></div>{{/no-image}}
    {{image}}
        {{no-overlay}}
            <img src=":image" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;">
        {{/no-overlay}}
        {{overlay}}
            <img src=":image" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;filter:grayscale(.75) contrast(1.15)">
        {{/overlay}}
    {{/image}}
    <div style="position:absolute;inset:0;background:linear-gradient(to top,rgba(0,0,0,.95) 0,rgba(0,0,0,.6) 45%,rgba(0,0,0,.15) 75%)"></div>
    <div style="position:absolute;left:18px;top:16px;z-index:20;display:flex;align-items:center;gap:8px;padding:6px 12px 6px 9px;border-radius:999px;background:rgba(0,0,0,.32);border:1px solid rgba(255,255,255,.16);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;white-space:nowrap">
        <span style="width:9px;height:9px;border-radius:50%;background:#d4ff00"></span>
        :brand
    </div>
    <div style="position:absolute;left:24px;right:24px;bottom:34px;text-align:center" dir="auto">
        <div style="display:inline-block;max-width:100%;padding:12px 22px;border-radius:20px;background:#d4ff00;color:#080808;box-shadow:0 14px 40px rgba(0,0,0,.45)">
            <h2 style="margin:0;font-size:30px;font-weight:700;line-height:1.02;letter-spacing:-.01em;text-transform:uppercase;white-space:pre-line" contenteditable="true">:title</h2>
        </div>
        {{body}}<p style="margin:16px auto 0;max-width:92%;padding:14px 18px;border-radius:18px;background:rgba(0,0,0,.34);border:1px solid rgba(255,255,255,.14);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);font-size:15px;font-weight:700;line-height:1.5;color:rgba(255,255,255,.9);white-space:pre-line" contenteditable="true">:body</p>{{/body}}
    </div>
</div>
HTML,
            ],
            [
                'slug' => 'sport-arena-cover',
                'title' => 'Sport Arena Cover',
                'description' => 'Use only for the first sports carousel slide. A dark magazine-style cover with a framed photo and a large stacked headline for a major match, star player, derby, or tournament story.',
                'properties' => [
                    'fields' => ['image', 'title'],
                    'themes' => ['sports', 'football', 'cover', 'magazine', 'matchday', 'star', 'dark', 'blue', 'black', 'white'],
                ],
                'slide' => <<<'HTML'
<div style="position:relative;width:100%;height:100%;overflow:hidden;box-sizing:border-box;background:#0a0b10;color:#fff;font-family:'Google Sans',Arial,Helvetica,sans-serif">
    <div style="position:absolute;left:34px;right:14px;top:60px;height:330px;border-radius:22px;background:#2f5bff"></div>
    {{no-image}}<div style="position:absolute;left:22px;right:26px;top:48px;height:330px;border-radius:22px;background:linear-gradient(145deg,#2d3142,#0d0e14)"></div>{{/no-image}}
    {{image}}
        {{no-overlay}}
            <img src=":image" alt="" style="position:absolute;left:22px;right:26px;top:48px;width:calc(100% - 48px);height:330px;border-radius:22px;object-fit:cover;object-position:center top;">
        {{/no-overlay}}
        {{overlay}}
            <img src=":image" alt="" style="position:absolute;left:22px;right:26px;top:48px;width:calc(100% - 48px);height:330px;border-radius:22px;object-fit:cover;object-position:center top;filter:grayscale(.75) contrast(1.15)">
        {{/overlay}}
    {{/image}}
    <div style="position:absolute;left:18px;top:16px;z-index:20;padding:6px 12px;border-radius:999px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.16);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);font-size:11px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;white-space:nowrap">:brand</div>
    <div style="position:absolute;right:22px;top:22px;display:flex;gap:4px">
        <span style="width:22px;height:5px;border-radius:3px;background:#2f5bff"></span>
        <span style="width:8px;height:5px;border-radius:3px;background:#fff"></span>
    </div>
    <div style="position:absolute;left:22px;right:22px;top:400px;bottom:26px;display:flex;flex-direction:column;justify-content:center" dir="auto">
        <h2 style="margin:0;font-size:25px;font-weight:700;line-height:.98;letter-spacing:-.015em;text-transform:uppercase" contenteditable="true">:title</h2>
        <div style="width:64px;height:6px;margin-top:16px;border-radius:3px;background:#2f5bff"></div>
    </div>
</div>
HTML,
            ],
            [
                'slug' => 'sport-arena-stat',
                'title' => 'Sport Arena Stat',
                'description' => 'Use when one sports number is the story: goals, assists, appearances, a record, a streak, a fee, or a ranking. Put only the number or short value in the title and what it means in the body.',
                'properties' => [
                    'fields' => ['image', 'title', 'body'],
                    'themes' => ['sports', 'football', 'statistic', 'record', 'numbers', 'data', 'dark', 'blue', 'black', 'white'],
                ],
                'slide' => <<<'HTML'
<div style="position:relative;width:100%;height:100%;overflow:hidden;box-sizing:border-box;background:#0a0b10;color:#fff;font-family:'Google Sans',Arial,Helvetica,sans-serif">
    {{no-image}}<div style="position:absolute;right:0;top:0;width:62%;height:100%;background:linear-gradient(160deg,#2d3142,#0a0b10)"></div>{{/no-image}}
    {{image}}
        {{no-overlay}}
            <img src=":image" alt="" style="position:absolute;right:0;top:0;width:62%;height:100%;object-fit:cover;object-position:center top;">
        {{/no-overlay}}
        {{overlay}}
            <img src=":image" alt="" style="position:absolute;right:0;top:0;width:62%;height:100%;object-fit:cover;object-position:center top;filter:grayscale(.85) contrast(1.15)">
        {{/overlay}}
    {{/image}}
    <div style="position:absolute;inset:0;background:linear-gradient(90deg,#0a0b10 0,#0a0b10 38%,rgba(10,11,16,.55) 62%,rgba(10,11,16,.1) 100%),linear-gradient(to top,#0a0b10 0,rgba(10,11,16,0) 45%)"></div>
    <div style="position:absolute;left:18px;top:16px;z-index:20;padding:6px 12px;border-radius:999px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.16);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);font-size:11px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;white-space:nowrap">:brand</div>
    <div style="position:absolute;left:0;top:0;bottom:0;width:6px;background:#2f5bff"></div>
    <div style="position:absolute;left:24px;right:24px;top:56px;bottom:34px;display:flex;flex-direction:column;justify-content:flex-end;overflow:hidden" dir="auto">
        <h2 style="margin:0;font-size:32px;font-weight:700;line-height:.95;letter-spacing:-.03em;color:#2f5bff;text-transform:uppercase;overflow-wrap:anywhere" contenteditable="true">:title</h2>
        <div style="width:48px;height:5px;margin:18px 0 16px;border-radius:3px;background:#fff"></div>
        {{body}}<p style="margin:0;max-width:82%;padding:14px 16px;border-radius:18px;background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.14);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);font-size:17px;font-weight:700;line-height:1.35;text-transform:uppercase;white-space:pre-line" contenteditable="true">:body</p>{{/body}}
    </div>
</div>
HTML,
            ],
            [
                'slug' => 'sport-arena-transfer',
                'title' => 'Sport Arena Transfer',
                'description' => 'Use for a confirmed or rumoured transfer, contract extension, loan, new coach appointment, or official club announcement. Put the player or coach and club in the title and the deal details in the body.',
                'properties' => [
                    'fields' => ['image', 'title', 'body'],
                    'themes' => ['sports', 'football', 'transfer', 'signing', 'official', 'announcement', 'contract', 'dark', 'blue', 'black', 'white'],
                ],
                'slide' => <<<'HTML'
<div style="position:relative;width:100%;height:100%;overflow:hidden;box-sizing:border-box;background:#0a0b10;color:#fff;font-family:'Google Sans',Arial,Helvetica,sans-serif">
    {{no-image}}<div style="position:absolute;inset:0;background:linear-gradient(160deg,#2d3142,#0a0b10 70%)"></div>{{/no-image}}
    {{image}}
        {{no-overlay}}
            <img src=":image" alt="" style="position:absolute;left:0;top:0;width:100%;height:68%;object-fit:cover;object-position:center top;">
        {{/no-overlay}}
        {{overlay}}
            <img src=":image" alt="" style="position:absolute;left:0;top:0;width:100%;height:68%;object-fit:cover;object-position:center top;filter:grayscale(.75) contrast(1.15)">
        {{/overlay}}
    {{/image}}
    <div style="position:absolute;left:0;right:0;top:0;height:68%;background:linear-gradient(to bottom,rgba(10,11,16,.5),rgba(10,11,16,0) 24%)"></div>
    <div style="position:absolute;left:0;right:0;bottom:0;height:48%;background:#0a0b10;clip-path:polygon(0 22%,100% 0,100% 100%,0 100%)"></div>
    <div style="position:absolute;left:0;right:0;bottom:0;height:48%;background:#2f5bff;clip-path:polygon(0 22%,100% 0,100% 3%,0 25%)"></div>
    <div style="position:absolute;left:22px;top:18px;z-index:20;padding:6px 12px;border-radius:999px;background:#2f5bff;font-size:11px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;white-space:nowrap">:brand</div>
    <div style="position:absolute;left:24px;right:24px;bottom:30px" dir="auto">
        <h2 style="margin:0;font-size:23px;font-weight:700;line-height:1.05;letter-spacing:-.01em;text-transform:uppercase" contenteditable="true">:title</h2>
        {{body}}<p style="margin:14px 0 0;padding:14px 16px;border-radius:18px;background:rgba(47,91,255,.14);border:1px solid rgba(47,91,255,.4);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);font-size:14px;font-weight:700;line-height:1.5;color:rgba(255,255,255,.84);white-space:pre-line" contenteditable="true">:body</p>{{/body}}
    </div>
</div>
HTML,
            ],
            [
                'slug' => 'sport-arena-points',
                'title' => 'Sport Arena Key Points',
                'description' => 'Use for a text-led slide that lists key facts, match takeaways, tactical notes, or numbered points. Put a short label in the title and the points on separate lines in the body.',
                'properties' => [
                    'fields' => ['image', 'title', 'body'],
                    'themes' => ['sports', 'football', 'key-points', 'takeaways', 'analysis', 'tactics', 'dark', 'blue', 'black', 'white'],
                ],
                'slide' => <<<'HTML'
<div style="position:relative;width:100%;height:100%;overflow:hidden;box-sizing:border-box;background:#0a0b10;color:#fff;font-family:'Google Sans',Arial,Helvetica,sans-serif">
    {{no-image}}<div style="position:absolute;left:0;right:0;top:0;height:170px;background:linear-gradient(145deg,#2d3142,#0a0b10)"></div>{{/no-image}}
    {{image}}
        {{no-overlay}}
            <img src=":image" alt="" style="position:absolute;left:0;top:0;width:100%;height:170px;object-fit:cover;">
        {{/no-overlay}}
        {{overlay}}
            <img src=":image" alt="" style="position:absolute;left:0;top:0;width:100%;height:170px;object-fit:cover;filter:grayscale(.85) contrast(1.15)">
        {{/overlay}}
    {{/image}}
    <div style="position:absolute;left:0;right:0;top:0;height:170px;background:linear-gradient(to bottom,rgba(10,11,16,.45),rgba(10,11,16,.2) 50%,#0a0b10)"></div>
    <div style="position:absolute;left:18px;top:16px;z-index:20;padding:6px 12px;border-radius:999px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.16);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);font-size:11px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;white-space:nowrap">:brand</div>
    <div style="position:absolute;left:24px;right:24px;top:138px;bottom:30px" dir="auto">
        <h2 style="display:inline-block;margin:0 0 20px;padding:6px 14px;border-radius:12px;background:#2f5bff;font-size:17px;font-weight:700;line-height:1.1;text-transform:uppercase" contenteditable="true">:title</h2>
        {{body}}<p style="margin:0;padding:18px 20px;border-radius:22px;background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.14);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);font-size:16px;font-weight:700;line-height:1.7;white-space:pre-line" contenteditable="true">:body</p>{{/body}}
    </div>
</div>
HTML,
            ],
            [
                'slug' => 'sport-arena-outro',
                'title' => 'Sport Arena Outro',
                'description' => 'Use only for the final sports carousel slide. Close with the key takeaway, what comes next, the next fixture, or a question for the audience, without repeating earlier slides.',
                'properties' => [
                    'fields' => ['image', 'title', 'body'],
                    'themes' => ['sports', 'football', 'conclusion', 'next-match', 'takeaway', 'engagement', 'dark', 'blue', 'black', 'white'],
                ],
                'slide' => <<<'HTML'
<div style="position:relative;width:100%;height:100%;overflow:hidden;box-sizing:border-box;background:#0a0b10;color:#fff;font-family:'Google Sans',Arial,Helvetica,sans-serif">
    {{no-image}}<div style="position:absolute;inset:0;background:radial-gradient(circle at 50% 35%,#1c2a6b 0,#0f1119 50%,#0a0b10 100%)"></div>{{/no-image}}
    {{image}}
        {{no-overlay}}
            <img src=":image" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:.3">
        {{/no-overlay}}
        {{overlay}}
            <img src=":image" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;filter:grayscale(1) contrast(1.15);opacity:.3">
        {{/overlay}}
    {{/image}}
    <div style="position:absolute;inset:0;background:linear-gradient(to bottom,rgba(10,11,16,.3),#0a0b10 82%)"></div>
    <div style="position:absolute;left:50%;top:50%;width:420px;height:420px;margin:-250px 0 0 -210px;border:2px solid rgba(47,91,255,.35);border-radius:50%"></div>
    <div style="position:absolute;left:50%;top:50%;width:300px;height:300px;margin:-190px 0 0 -150px;border:2px solid rgba(47,91,255,.2);border-radius:50%"></div>
    <div style="position:absolute;left:18px;top:16px;z-index:20;padding:6px 12px;border-radius:999px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.16);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);font-size:11px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;white-space:nowrap">:brand</div>
    <div style="position:absolute;left:28px;right:28px;top:90px;bottom:40px;display:flex;flex-direction:column;justify-content:center;text-align:center" dir="auto">
        <h2 style="margin:0;font-size:24px;font-weight:700;line-height:1.02;letter-spacing:-.01em;text-transform:uppercase" contenteditable="true">:title</h2>
        <div style="display:flex;justify-content:center;gap:5px;margin:20px 0">
            <span style="width:44px;height:6px;border-radius:3px;background:#2f5bff"></span>
            <span style="width:12px;height:6px;border-radius:3px;background:#fff"></span>
        </div>
        {{body}}<p style="margin:0 auto;max-width:92%;padding:16px 18px;border-radius:22px;background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.14);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);font-size:16px;font-weight:700;line-height:1.55;color:rgba(255,255,255,.82);white-space:pre-line" contenteditable="true">:body</p>{{/body}}
    </div>
    <div style="position:absolute;left:0;right:0;bottom:0;height:8px;background:#2f5bff"></div>
</div>
HTML,
            ],
            [
                'slug' => 'sport-hoops-cover',
                'title' => 'Sport Hoops Cover',
                'description' => 'Use only for the first basketball carousel slide. A bold yellow poster with a big headline and a cut-out game photo for a big basketball game, dunk, buzzer-beater, trade, or player story.',
                'properties' => [
                    'fields' => ['image', 'title'],
                    'themes' => ['sports', 'basketball', 'nba', 'cover', 'poster', 'game-night', 'yellow', 'black', 'white'],
                ],
                'slide' => <<<'HTML'
<div style="position:relative;width:100%;height:100%;overflow:hidden;box-sizing:border-box;background:#ffd400;color:#0b0b0b;font-family:'Google Sans',Arial,Helvetica,sans-serif">
    <div style="position:absolute;right:-60px;top:150px;width:300px;height:300px;background:repeating-linear-gradient(135deg,rgba(11,11,11,.14) 0,rgba(11,11,11,.14) 2px,transparent 2px,transparent 14px)"></div>
    {{no-image}}<div style="position:absolute;left:18px;right:18px;top:250px;bottom:18px;border-radius:24px;background:linear-gradient(145deg,#3a3a3a,#0b0b0b)"></div>{{/no-image}}
    {{image}}
        {{no-overlay}}
            <img src=":image" alt="" style="position:absolute;left:18px;top:250px;width:calc(100% - 36px);height:317px;border-radius:24px;object-fit:cover;object-position:center top;">
        {{/no-overlay}}
        {{overlay}}
            <img src=":image" alt="" style="position:absolute;left:18px;top:250px;width:calc(100% - 36px);height:317px;border-radius:24px;object-fit:cover;object-position:center top;filter:grayscale(1) contrast(1.15)">
        {{/overlay}}
    {{/image}}
    <div style="position:absolute;left:18px;top:16px;z-index:20;padding:6px 12px;border-radius:999px;background:#0b0b0b;color:#ffd400;font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;white-space:nowrap">:brand</div>
    <div style="position:absolute;right:18px;top:20px;display:flex;gap:4px">
        <span style="width:22px;height:6px;border-radius:3px;background:#0b0b0b"></span>
        <span style="width:8px;height:6px;border-radius:3px;background:#0b0b0b"></span>
    </div>
    <div style="position:absolute;left:22px;right:22px;top:58px;height:180px;display:flex;flex-direction:column;justify-content:flex-end;overflow:hidden" dir="auto">
        <h2 style="margin:0;font-size:32px;font-weight:700;line-height:1;letter-spacing:-.02em;text-transform:uppercase" contenteditable="true">:title</h2>
    </div>
    <div style="position:absolute;right:34px;bottom:34px;z-index:5;width:46px;height:46px;border-radius:50%;background:rgba(255,212,0,.85);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);display:flex;align-items:center;justify-content:center">
        <span style="width:0;height:0;border-top:8px solid transparent;border-bottom:8px solid transparent;border-left:12px solid #0b0b0b;margin-left:3px"></span>
    </div>
</div>
HTML,
            ],
            [
                'slug' => 'sport-hoops-score',
                'title' => 'Sport Hoops Final Score',
                'description' => 'Use when a basketball final score is the main fact. Put only the score with team abbreviations in the title, for example "LAL 112-108 BOS", and the top scorers, overtime, or series context in the body.',
                'properties' => [
                    'fields' => ['image', 'title', 'body'],
                    'themes' => ['sports', 'basketball', 'nba', 'score', 'final', 'result', 'playoffs', 'yellow', 'black', 'white'],
                ],
                'slide' => <<<'HTML'
<div style="position:relative;width:100%;height:100%;overflow:hidden;box-sizing:border-box;background:#0b0b0b;color:#fff;font-family:'Google Sans',Arial,Helvetica,sans-serif">
    {{no-image}}<div style="position:absolute;inset:0;background:linear-gradient(150deg,#333,#0b0b0b 70%)"></div>{{/no-image}}
    {{image}}
        {{no-overlay}}
            <img src=":image" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;">
        {{/no-overlay}}
        {{overlay}}
            <img src=":image" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;filter:grayscale(1) contrast(1.2)">
        {{/overlay}}
    {{/image}}
    <div style="position:absolute;inset:0;background:linear-gradient(to top,rgba(11,11,11,.95) 0,rgba(11,11,11,.55) 46%,rgba(11,11,11,.1) 76%)"></div>
    <div style="position:absolute;right:18px;top:18px;width:120px;height:120px;border-radius:22px;background:repeating-linear-gradient(135deg,#ffd400 0,#ffd400 10px,transparent 10px,transparent 22px)"></div>
    <div style="position:absolute;left:18px;top:16px;z-index:20;padding:6px 12px;border-radius:999px;background:#ffd400;color:#0b0b0b;font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;white-space:nowrap">:brand</div>
    <div style="position:absolute;left:18px;right:18px;bottom:18px" dir="auto">
        <div style="padding:16px 20px;border-radius:24px;background:#ffd400;color:#0b0b0b;box-shadow:0 14px 40px rgba(0,0,0,.45)">
            <h2 style="margin:0;font-size:30px;font-weight:700;line-height:1.05;letter-spacing:-.01em;text-transform:uppercase;white-space:pre-line" contenteditable="true">:title</h2>
        </div>
        {{body}}<p style="margin:10px 0 0;padding:14px 18px;border-radius:20px;background:rgba(11,11,11,.42);border:1px solid rgba(255,212,0,.35);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);font-size:15px;font-weight:600;line-height:1.5;color:rgba(255,255,255,.9);white-space:pre-line" contenteditable="true">:body</p>{{/body}}
    </div>
</div>
HTML,
            ],
            [
                'slug' => 'sport-hoops-statline',
                'title' => 'Sport Hoops Stat Line',
                'description' => 'Use for a standout basketball performance. Put the player name in the title and the stat line in the body, one stat per line, for example "38 PTS", "12 REB", "9 AST".',
                'properties' => [
                    'fields' => ['image', 'title', 'body'],
                    'themes' => ['sports', 'basketball', 'nba', 'player', 'stat-line', 'triple-double', 'performance', 'yellow', 'black', 'white'],
                ],
                'slide' => <<<'HTML'
<div style="position:relative;width:100%;height:100%;overflow:hidden;box-sizing:border-box;background:#ffd400;color:#0b0b0b;font-family:'Google Sans',Arial,Helvetica,sans-serif">
    <div style="position:absolute;left:-40px;bottom:-40px;width:240px;height:240px;background:repeating-linear-gradient(135deg,rgba(11,11,11,.14) 0,rgba(11,11,11,.14) 2px,transparent 2px,transparent 14px)"></div>
    {{no-image}}<div style="position:absolute;right:18px;top:18px;bottom:18px;width:52%;border-radius:24px;background:linear-gradient(160deg,#3a3a3a,#0b0b0b)"></div>{{/no-image}}
    {{image}}
        {{no-overlay}}
            <img src=":image" alt="" style="position:absolute;right:18px;top:18px;width:52%;height:549px;border-radius:24px;object-fit:cover;object-position:center top;">
        {{/no-overlay}}
        {{overlay}}
            <img src=":image" alt="" style="position:absolute;right:18px;top:18px;width:52%;height:549px;border-radius:24px;object-fit:cover;object-position:center top;filter:grayscale(1) contrast(1.15)">
        {{/overlay}}
    {{/image}}
    <div style="position:absolute;left:18px;top:16px;z-index:20;padding:6px 12px;border-radius:999px;background:#0b0b0b;color:#ffd400;font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;white-space:nowrap">:brand</div>
    <div style="position:absolute;left:22px;top:64px;bottom:24px;width:46%;display:flex;flex-direction:column;justify-content:flex-end;overflow:hidden" dir="auto">
        <h2 style="margin:0 0 16px;font-size:24px;font-weight:700;line-height:1.05;text-transform:uppercase;overflow-wrap:anywhere" contenteditable="true">:title</h2>
        {{body}}<p style="margin:0 -50px 0 0;position:relative;z-index:5;padding:16px 20px;border-radius:22px;background:rgba(11,11,11,.82);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);color:#ffd400;font-size:24px;font-weight:700;line-height:1.35;text-transform:uppercase;white-space:pre-line" contenteditable="true">:body</p>{{/body}}
    </div>
</div>
HTML,
            ],
            [
                'slug' => 'sport-hoops-matchup',
                'title' => 'Sport Hoops Matchup',
                'description' => 'Use for an upcoming basketball game, playoff series, rivalry, or head-to-head preview. Put the two teams in the title, for example "Lakers vs Celtics", and the time, venue, or series state in the body.',
                'properties' => [
                    'fields' => ['image', 'title', 'body'],
                    'themes' => ['sports', 'basketball', 'nba', 'matchup', 'preview', 'game-day', 'playoffs', 'yellow', 'black', 'white'],
                ],
                'slide' => <<<'HTML'
<div style="position:relative;width:100%;height:100%;overflow:hidden;box-sizing:border-box;background:#0b0b0b;color:#fff;font-family:'Google Sans',Arial,Helvetica,sans-serif">
    {{no-image}}<div style="position:absolute;inset:0;background:linear-gradient(135deg,#333,#0b0b0b 60%)"></div>{{/no-image}}
    {{image}}
        {{no-overlay}}
            <img src=":image" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;">
        {{/no-overlay}}
        {{overlay}}
            <img src=":image" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;filter:grayscale(1) contrast(1.2)">
        {{/overlay}}
    {{/image}}
    <div style="position:absolute;inset:0;background:rgba(11,11,11,.45)"></div>
    <div style="position:absolute;left:-60px;top:230px;width:620px;height:120px;background:#ffd400;transform:rotate(-14deg)"></div>
    <div style="position:absolute;left:-60px;top:362px;width:620px;height:14px;background:repeating-linear-gradient(90deg,#ffd400 0,#ffd400 18px,transparent 18px,transparent 28px);transform:rotate(-14deg)"></div>
    <div style="position:absolute;left:18px;top:16px;z-index:20;padding:6px 12px;border-radius:999px;background:#ffd400;color:#0b0b0b;font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;white-space:nowrap">:brand</div>
    <div style="position:absolute;left:28px;right:28px;top:70px;bottom:28px;display:flex;flex-direction:column;justify-content:center;align-items:center;text-align:center" dir="auto">
        <div style="padding:20px 22px;border-radius:26px;background:rgba(11,11,11,.55);border:1px solid rgba(255,212,0,.4);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px)">
            <h2 style="margin:0;font-size:28px;font-weight:700;line-height:1.08;text-transform:uppercase" contenteditable="true">:title</h2>
            {{body}}<p style="margin:14px 0 0;padding:8px 16px;border-radius:999px;background:#ffd400;color:#0b0b0b;font-size:14px;font-weight:700;line-height:1.4;white-space:pre-line" contenteditable="true">:body</p>{{/body}}
        </div>
    </div>
</div>
HTML,
            ],
            [
                'slug' => 'sport-hoops-outro',
                'title' => 'Sport Hoops Outro',
                'description' => 'Use only for the final basketball carousel slide. Close with the takeaway, standings impact, next game, or a question for the audience, without repeating earlier slides.',
                'properties' => [
                    'fields' => ['image', 'title', 'body'],
                    'themes' => ['sports', 'basketball', 'nba', 'conclusion', 'next-game', 'standings', 'engagement', 'yellow', 'black', 'white'],
                ],
                'slide' => <<<'HTML'
<div style="position:relative;width:100%;height:100%;overflow:hidden;box-sizing:border-box;background:#0b0b0b;color:#fff;font-family:'Google Sans',Arial,Helvetica,sans-serif">
    {{no-image}}<div style="position:absolute;inset:0;background:radial-gradient(circle at 50% 30%,#2a2a2a 0,#0b0b0b 70%)"></div>{{/no-image}}
    {{image}}
        {{no-overlay}}
            <img src=":image" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:.3">
        {{/no-overlay}}
        {{overlay}}
            <img src=":image" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;filter:grayscale(1) contrast(1.15);opacity:.3">
        {{/overlay}}
    {{/image}}
    <div style="position:absolute;inset:0;background:linear-gradient(to bottom,rgba(11,11,11,.2),#0b0b0b 85%)"></div>
    <div style="position:absolute;right:18px;top:18px;width:110px;height:110px;border-radius:22px;background:repeating-linear-gradient(135deg,#ffd400 0,#ffd400 10px,transparent 10px,transparent 22px)"></div>
    <div style="position:absolute;left:18px;bottom:18px;width:80px;height:80px;border-radius:20px;background:repeating-linear-gradient(135deg,#ffd400 0,#ffd400 10px,transparent 10px,transparent 22px)"></div>
    <div style="position:absolute;left:18px;top:16px;z-index:20;padding:6px 12px;border-radius:999px;background:#ffd400;color:#0b0b0b;font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;white-space:nowrap">:brand</div>
    <div style="position:absolute;left:28px;right:28px;top:90px;bottom:60px;display:flex;flex-direction:column;justify-content:center;text-align:center" dir="auto">
        <h2 style="margin:0;font-size:28px;font-weight:700;line-height:1.05;color:#ffd400;text-transform:uppercase" contenteditable="true">:title</h2>
        <div style="display:flex;justify-content:center;gap:5px;margin:18px 0">
            <span style="width:44px;height:6px;border-radius:3px;background:#ffd400"></span>
            <span style="width:12px;height:6px;border-radius:3px;background:#fff"></span>
        </div>
        {{body}}<p style="margin:0 auto;max-width:92%;padding:16px 18px;border-radius:22px;background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.14);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);font-size:16px;font-weight:600;line-height:1.55;color:rgba(255,255,255,.88);white-space:pre-line" contenteditable="true">:body</p>{{/body}}
    </div>
</div>
HTML,
            ],
        ];
    }
}

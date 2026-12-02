<?php

namespace Database\Seeders;

use App\Models\Layout;
use Illuminate\Database\Seeder;

/**
 * "Chess" layouts: clean off-white slides, big uppercase navy headlines,
 * teal accents, the slide number, and black-and-white chess photos
 * (CC0, see public/layout-assets/chess/CREDITS.md).
 *
 * The photos are part of the design (asset:… images), so these layouts
 * look the same whatever the article photo is.
 */
class ChessLayoutSeeder extends Seeder
{
    private const BG = '#f7f7f4';

    private const INK = '#0f2537';

    private const TEAL = '#0d7377';

    private const TEXT = '#3d4752';

    public function run(): void
    {
        foreach ($this->layouts() as $layout) {
            Layout::query()->updateOrCreate(
                ['slug' => $layout['slug']],
                [
                    'name' => $layout['name'],
                    'description' => $layout['description'],
                    'template' => $layout['template'],
                    'grayscale' => false,
                    'active' => true,
                ],
            );
        }
    }

    /** Slide number (teal) and brand (grey) along the top. */
    private function header(string $color = self::TEAL, string $brand = '#6b7280'): string
    {
        return "<div style=\"position:absolute;left:30px;right:30px;top:26px;z-index:5;display:flex;align-items:center;justify-content:space-between;font-size:11px;letter-spacing:.16em;text-transform:uppercase\">"
            ."<span style=\"display:flex;align-items:center;gap:10px;font-weight:800;color:{$color}\">:number<span style=\"display:block;width:26px;height:2px;background:{$color}\"></span></span>"
            ."<span style=\"font-weight:700;color:{$brand}\">:brand</span></div>";
    }

    /** A chess photo. On light slides "multiply" lets the photo's white take the slide colour. */
    private function photo(string $file, string $style, bool $blend = true): string
    {
        $blendCss = $blend ? ';mix-blend-mode:multiply' : '';

        return "<img src=\"asset:chess/{$file}\" alt=\"\" style=\"position:absolute;{$style}{$blendCss}\">";
    }

    private function wrap(string $inner, string $bg = self::BG, string $ink = self::INK): string
    {
        return "<div style=\"position:relative;width:100%;height:100%;overflow:hidden;box-sizing:border-box;background:{$bg};color:{$ink};font-family:'Google Sans',Arial,Helvetica,sans-serif\">{$inner}</div>";
    }

    private function layouts(): array
    {
        $ink = self::INK;
        $teal = self::TEAL;
        $text = self::TEXT;
        $bg = self::BG;
        $fadeDown = "background:linear-gradient({$bg} 0%,rgba(247,247,244,0) 100%)";

        return [
            [
                'slug' => 'chess-cover',
                'name' => 'Chess · Cover',
                'description' => 'Chess theme. Use only for the first carousel slide: a big headline with a short line under it over a full chess set. Keep the title short (2–5 words).',
                'template' => $this->wrap(
                    $this->header()
                    ."<div style=\"position:absolute;left:30px;right:30px;top:78px\" dir=\"auto\">"
                    ."<h2 style=\"margin:0;font-size:42px;font-weight:800;line-height:1.02;letter-spacing:-.02em;text-transform:uppercase;color:{$ink}\">:title</h2>"
                    ."<div style=\"width:54px;height:5px;margin:16px 0 12px;border-radius:3px;background:{$teal}\"></div>"
                    ."{{body}}<p style=\"margin:0;max-width:86%;font-size:14px;line-height:1.5;color:{$text}\">:body</p>{{/body}}</div>"
                    .$this->photo('chess-board-set.jpg', 'left:-10px;right:-10px;bottom:-6px;width:calc(100% + 20px);height:250px;object-fit:cover;object-position:center 70%')
                    ."<div style=\"position:absolute;left:0;right:0;bottom:200px;height:60px;{$fadeDown}\"></div>",
                ),
            ],
            [
                'slug' => 'chess-knight-side',
                'name' => 'Chess · Knight beside',
                'description' => 'Chess theme. A headline and 1–3 short sentences on the left, a dark knight and rook on the right. Good for a key statement or a strong fact.',
                'template' => $this->wrap(
                    $this->header()
                    .$this->photo('chess-knights-dark.jpg', 'right:-30px;bottom:0;width:62%;height:78%;object-fit:cover;object-position:left bottom')
                    ."<div style=\"position:absolute;right:0;bottom:0;width:62%;height:78%;background:linear-gradient(90deg,{$bg} 0%,rgba(247,247,244,0) 35%)\"></div>"
                    ."<div style=\"position:absolute;left:30px;top:82px;width:56%\" dir=\"auto\">"
                    ."<h2 style=\"margin:0;font-size:36px;font-weight:800;line-height:1.02;letter-spacing:-.02em;text-transform:uppercase\">:title</h2>"
                    ."{{body}}<p style=\"margin:18px 0 0;font-size:14px;line-height:1.55;color:{$text};white-space:pre-line\">:body</p>{{/body}}"
                    ."<div style=\"width:40px;height:4px;margin-top:18px;border-radius:2px;background:{$teal}\"></div></div>",
                ),
            ],
            [
                'slug' => 'chess-royals-top',
                'name' => 'Chess · Royals above',
                'description' => 'Chess theme. White king and queen across the top, the headline and text underneath. Good for "think before you move" style points or context.',
                'template' => $this->wrap(
                    $this->photo('chess-royals-light.jpg', 'left:0;right:0;top:0;width:100%;height:300px;object-fit:cover;object-position:center 0%')
                    ."<div style=\"position:absolute;left:0;right:0;top:220px;height:85px;background:linear-gradient(rgba(247,247,244,0),{$bg})\"></div>"
                    .$this->header()
                    ."<div style=\"position:absolute;left:30px;right:30px;top:300px\" dir=\"auto\">"
                    ."<h2 style=\"margin:0;font-size:34px;font-weight:800;line-height:1.03;letter-spacing:-.02em;text-transform:uppercase\">:title</h2>"
                    ."{{body}}<p style=\"margin:14px 0 0;font-size:14px;line-height:1.55;color:{$text};white-space:pre-line\">:body</p>{{/body}}</div>",
                ),
            ],
            [
                'slug' => 'chess-statement',
                'name' => 'Chess · Statement',
                'description' => 'Chess theme. A bold statement headline with a short explanation, dark king and queen along the bottom. Good for a main message or a lesson.',
                'template' => $this->wrap(
                    $this->header()
                    ."<div style=\"position:absolute;left:30px;right:30px;top:80px\" dir=\"auto\">"
                    ."<h2 style=\"margin:0;font-size:38px;font-weight:800;line-height:1.02;letter-spacing:-.02em;text-transform:uppercase\">:title</h2>"
                    ."{{body}}<p style=\"margin:16px 0 0;max-width:80%;font-size:14px;line-height:1.55;color:{$text};white-space:pre-line\">:body</p>{{/body}}</div>"
                    .$this->photo('chess-king-queen-dark.jpg', 'left:0;right:0;bottom:0;width:100%;height:240px;object-fit:cover;object-position:center 40%')
                    ."<div style=\"position:absolute;left:0;right:0;bottom:190px;height:60px;{$fadeDown}\"></div>",
                ),
            ],
            [
                'slug' => 'chess-lone-pieces',
                'name' => 'Chess · Two pieces',
                'description' => 'Chess theme. Text on the left, a black and a white piece standing alone on the right. Good for contrasts, choices, rivalries or "one versus one".',
                'template' => $this->wrap(
                    $this->header()
                    .$this->photo('chess-lone-pieces.jpg', 'right:14px;bottom:24px;width:36%;height:72%;object-fit:contain;object-position:center bottom')
                    ."<div style=\"position:absolute;left:30px;top:84px;width:58%\" dir=\"auto\">"
                    ."<h2 style=\"margin:0;font-size:34px;font-weight:800;line-height:1.03;letter-spacing:-.02em;text-transform:uppercase\">:title</h2>"
                    ."{{body}}<p style=\"margin:18px 0 0;font-size:14px;line-height:1.55;color:{$text};white-space:pre-line\">:body</p>{{/body}}"
                    ."<div style=\"width:40px;height:4px;margin-top:18px;border-radius:2px;background:{$teal}\"></div></div>",
                ),
            ],
            [
                'slug' => 'chess-back-rank',
                'name' => 'Chess · Board below',
                'description' => 'Chess theme. Headline and text at the top, a row of pieces on the board below. Good for a change, a turning point or what happens next.',
                'template' => $this->wrap(
                    $this->header()
                    ."<div style=\"position:absolute;left:30px;right:30px;top:80px\" dir=\"auto\">"
                    ."<h2 style=\"margin:0;font-size:36px;font-weight:800;line-height:1.02;letter-spacing:-.02em;text-transform:uppercase\">:title</h2>"
                    ."{{body}}<p style=\"margin:14px 0 0;max-width:86%;font-size:14px;line-height:1.55;color:{$text};white-space:pre-line\">:body</p>{{/body}}"
                    ."<p style=\"margin:14px 0 0;font-size:12px;font-weight:800;letter-spacing:.06em;color:{$teal};text-transform:uppercase\">:brand</p></div>"
                    .$this->photo('chess-back-rank.jpg', 'left:0;right:0;bottom:0;width:100%;height:235px;object-fit:cover;object-position:center 60%')
                    ."<div style=\"position:absolute;left:0;right:0;bottom:185px;height:60px;{$fadeDown}\"></div>",
                ),
            ],
            [
                'slug' => 'chess-knight-left',
                'name' => 'Chess · Light knight',
                'description' => 'Chess theme. Light knight and pieces on the left, headline and text on the right. Good for a role, a person, or "every piece has a purpose" points.',
                'template' => $this->wrap(
                    $this->header()
                    .$this->photo('chess-knights-light.jpg', 'left:-30px;bottom:0;width:58%;height:80%;object-fit:cover;object-position:right bottom')
                    ."<div style=\"position:absolute;left:0;bottom:0;width:58%;height:80%;background:linear-gradient(270deg,{$bg} 0%,rgba(247,247,244,0) 35%)\"></div>"
                    ."<div style=\"position:absolute;right:30px;top:84px;width:48%\" dir=\"auto\">"
                    ."<h2 style=\"margin:0;font-size:32px;font-weight:800;line-height:1.03;letter-spacing:-.02em;text-transform:uppercase\">:title</h2>"
                    ."{{body}}<p style=\"margin:16px 0 0;font-size:13.5px;line-height:1.55;color:{$text};white-space:pre-line\">:body</p>{{/body}}</div>",
                ),
            ],
            [
                'slug' => 'chess-dark-quote',
                'name' => 'Chess · Dark quote',
                'description' => 'Chess theme, dark slide. A lone king and its shadow, with a quote or a strong one-line idea in white. Use for real quotes (speaker in the text) or a dramatic moment.',
                'template' => $this->wrap(
                    $this->photo('chess-queen-shadow.jpg', 'left:0;right:0;top:0;width:100%;height:58%;object-fit:cover;object-position:60% 50%', false)
                    ."<div style=\"position:absolute;left:0;right:0;top:35%;height:24%;background:linear-gradient(rgba(10,22,33,0),#0a1621)\"></div>"
                    .$this->header('#5eead4', '#94a3b8')
                    ."<div style=\"position:absolute;left:30px;right:30px;bottom:44px\" dir=\"auto\">"
                    ."<div style=\"font-size:54px;line-height:.6;font-weight:800;color:#5eead4\">&ldquo;</div>"
                    ."<h2 style=\"margin:8px 0 0;font-size:28px;font-weight:800;line-height:1.12;letter-spacing:-.01em;color:#fff\">:title</h2>"
                    ."{{body}}<p style=\"margin:14px 0 0;font-size:13px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#5eead4\">:body</p>{{/body}}</div>",
                    '#0a1621',
                    '#ffffff',
                ),
            ],
            [
                'slug' => 'chess-list',
                'name' => 'Chess · Key points',
                'description' => 'Chess theme. A short question or label as the title and 3–6 short points as the text, one per line. Good for lessons, takeaways or tips.',
                'template' => $this->wrap(
                    $this->header()
                    .$this->photo('chess-front-pieces.jpg', 'right:-40px;bottom:0;width:60%;height:40%;object-fit:cover;object-position:left 60%')
                    ."<div style=\"position:absolute;right:0;bottom:0;width:60%;height:40%;background:linear-gradient(90deg,{$bg} 0%,rgba(247,247,244,0) 40%),linear-gradient({$bg} 0%,rgba(247,247,244,0) 30%)\"></div>"
                    ."<div style=\"position:absolute;left:30px;right:30px;top:80px\" dir=\"auto\">"
                    ."<h2 style=\"margin:0;font-size:32px;font-weight:800;line-height:1.04;letter-spacing:-.02em;text-transform:uppercase\">:title</h2>"
                    ."{{body}}<p style=\"margin:18px 0 0;padding-left:14px;border-left:3px solid {$teal};max-width:64%;font-size:14px;font-weight:600;line-height:1.85;color:{$text};white-space:pre-line\">:body</p>{{/body}}</div>",
                ),
            ],
            [
                'slug' => 'chess-outro',
                'name' => 'Chess · Outro',
                'description' => 'Chess theme. Use only for the last carousel slide: a closing headline, the takeaway or what comes next, and the account name as a sign-off.',
                'template' => $this->wrap(
                    $this->header()
                    .$this->photo('chess-board-set.jpg', 'right:-60px;top:60px;width:70%;height:42%;object-fit:cover;object-position:60% 50%')
                    ."<div style=\"position:absolute;right:0;top:60px;width:70%;height:42%;background:linear-gradient(90deg,{$bg} 0%,rgba(247,247,244,0) 35%),linear-gradient(0deg,{$bg} 0%,rgba(247,247,244,0) 30%)\"></div>"
                    ."<div style=\"position:absolute;left:30px;right:30px;bottom:44px\" dir=\"auto\">"
                    ."<h2 style=\"margin:0;font-size:38px;font-weight:800;line-height:1.02;letter-spacing:-.02em;text-transform:uppercase\">:title</h2>"
                    ."{{body}}<p style=\"margin:14px 0 0;max-width:88%;font-size:14px;line-height:1.55;color:{$text};white-space:pre-line\">:body</p>{{/body}}"
                    ."<div style=\"display:flex;align-items:center;gap:10px;margin-top:20px\"><span style=\"width:30px;height:3px;border-radius:2px;background:{$teal}\"></span>"
                    ."<span style=\"font-size:13px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:{$teal}\">:brand</span></div></div>",
                ),
            ],
        ];
    }
}

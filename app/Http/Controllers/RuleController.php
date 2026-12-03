<?php

namespace App\Http\Controllers;

use App\Models\Feed;
use App\Models\InstagramAccount;
use App\Models\Layout;
use App\Models\Rule;
use App\Services\CaptionBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RuleController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Rules/Index', [
            'rules' => Rule::with(['feed:id,name', 'instagramAccount:id,platform,name,username', 'layout:id,name'])->orderBy('name')->get(),
            'ready' => Feed::exists() && InstagramAccount::exists() && Layout::exists(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Rules/Form', [...$this->options(), 'rule' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        Rule::create($this->validated($request));

        return to_route('rules.index')->with('success', 'Rule created.');
    }

    public function edit(Rule $rule): Response
    {
        return Inertia::render('Rules/Form', [...$this->options(), 'rule' => $rule]);
    }

    public function update(Request $request, Rule $rule): RedirectResponse
    {
        $rule->update($this->validated($request));

        return to_route('rules.index')->with('success', 'Rule saved.');
    }

    public function destroy(Rule $rule): RedirectResponse
    {
        $rule->delete();

        return to_route('rules.index')->with('success', 'Rule deleted.');
    }

    private function options(): array
    {
        return [
            'feeds' => Feed::orderBy('name')->get(['id', 'name', 'type']),
            'accounts' => InstagramAccount::orderBy('platform')->orderBy('name')->get(['id', 'platform', 'name', 'username']),
            'layouts' => Layout::active()->orderBy('name')->get(['id', 'name', 'description']),
            'defaultCaption' => Rule::DEFAULT_CAPTION,
            'placeholders' => CaptionBuilder::PLACEHOLDERS,
            'aiAvailable' => app(\App\Services\AiPostDesigner::class)->available(),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'feed_id' => ['required', 'exists:feeds,id'],
            'instagram_account_id' => ['required', 'exists:instagram_accounts,id'],
            'layout_id' => ['required', 'exists:layouts,id'],
            'auto_publish' => ['boolean'],
            'use_ai' => ['boolean'],
            'ai_format' => ['required', 'in:auto,carousel'],
            'group_stories' => ['boolean'],
            'videos_as_reels' => ['boolean'],
            'caption_template' => ['required', 'string', 'max:2200'],
            'hashtags' => ['nullable', 'string', 'max:1024'],
            'active' => ['boolean'],
        ]);
    }
}

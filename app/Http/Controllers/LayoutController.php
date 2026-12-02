<?php

namespace App\Http\Controllers;

use App\Jobs\WarmLayoutThumbnail;
use App\Models\Layout;
use App\Services\LayoutThumbnails;
use App\Services\SlideRenderer;
use Database\Seeders\SportLayoutSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class LayoutController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Layouts/Index', [
            'layouts' => Layout::withCount('rules')->orderBy('name')->get(['id', 'name', 'slug', 'description', 'template', 'grayscale', 'active', 'updated_at']),
            ...$this->samples(),
        ]);
    }

    public function create(Request $request): Response
    {
        $copy = $request->integer('copy') ? Layout::find($request->integer('copy')) : null;

        return Inertia::render('Layouts/Form', [
            'layout' => $copy ? [
                ...$copy->only('description', 'template', 'grayscale'),
                'name' => $copy->name.' (copy)',
                'slug' => $copy->slug.'-copy',
            ] : null,
            'isNew' => true,
            ...$this->samples(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $layout = Layout::create($this->validated($request, null));
        WarmLayoutThumbnail::dispatch($layout);

        return to_route('layouts.edit', $layout)->with('success', 'Layout created.');
    }

    public function edit(Layout $layout): Response
    {
        return Inertia::render('Layouts/Form', ['layout' => $layout, 'isNew' => false, ...$this->samples()]);
    }

    public function update(Request $request, Layout $layout): RedirectResponse
    {
        $layout->update($this->validated($request, $layout));
        WarmLayoutThumbnail::dispatch($layout);

        return back()->with('success', 'Layout saved.');
    }

    public function destroy(Layout $layout): RedirectResponse
    {
        if ($layout->rules()->exists()) {
            return back()->with('error', 'This layout is used by a rule. Change the rule first.');
        }

        $layout->delete();

        return to_route('layouts.index')->with('success', 'Layout deleted.');
    }

    public function importChess(): RedirectResponse
    {
        app(\Database\Seeders\ChessLayoutSeeder::class)->run();
        Layout::where('slug', 'like', 'chess-%')->get()->each(fn (Layout $layout) => WarmLayoutThumbnail::dispatch($layout));

        return back()->with('success', 'Chess layouts imported (10 layouts with black-and-white chess photos).');
    }

    public function importSport(): RedirectResponse
    {
        app(SportLayoutSeeder::class)->run();
        Layout::all()->each(fn (Layout $layout) => WarmLayoutThumbnail::dispatch($layout));

        return back()->with('success', 'Sport layouts imported.');
    }

    /** Cached sample render for the layout list. */
    public function thumbnail(Layout $layout, LayoutThumbnails $thumbnails): HttpResponse
    {
        return response($thumbnails->get($layout), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    /** Live preview for the layout form; POST because templates are long. */
    public function preview(Request $request, SlideRenderer $renderer): HttpResponse
    {
        $data = $request->validate([
            'template' => ['required', 'string', 'max:200000'],
            'grayscale' => ['boolean'],
            'title' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string', 'max:2000'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'brand' => ['nullable', 'string', 'max:60'],
        ]);

        try {
            $jpeg = $renderer->render(
                $data['template'],
                ($data['title'] ?? null) ?: LayoutThumbnails::SAMPLE_TITLE,
                str_contains($data['template'], ':body') ? ($data['body'] ?? LayoutThumbnails::SAMPLE_BODY) : null,
                $data['image_url'] ?? null,
                $data['brand'] ?? \App\Models\InstagramAccount::previewBrand(),
                $request->boolean('grayscale'),
            );
        } catch (Throwable $e) {
            return response($e->getMessage(), 422, ['Content-Type' => 'text/plain']);
        }

        return response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'no-store']);
    }

    private function samples(): array
    {
        return ['sampleTitle' => LayoutThumbnails::SAMPLE_TITLE, 'sampleBody' => LayoutThumbnails::SAMPLE_BODY, 'sampleBrand' => \App\Models\InstagramAccount::previewBrand()];
    }

    private function validated(Request $request, ?Layout $layout): array
    {
        $request->merge(['slug' => Str::slug($request->input('slug') ?: $request->input('name'))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', Rule::unique('layouts', 'slug')->ignore($layout)],
            'description' => ['nullable', 'string', 'max:2000'],
            'template' => ['required', 'string', 'max:200000'],
            'grayscale' => ['boolean'],
            'active' => ['boolean'],
        ]);
    }
}

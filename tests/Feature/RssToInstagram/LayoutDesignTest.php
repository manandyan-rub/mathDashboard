<?php

namespace Tests\Feature\RssToInstagram;

use App\Models\Layout;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class LayoutDesignTest extends TestCase
{
    use RefreshDatabase;

    private function design(): array
    {
        return [
            'version' => 1,
            'background' => ['type' => 'solid', 'color' => '#111111'],
            'layers' => [
                ['id' => 'a1', 'type' => 'text', 'field' => 'title', 'x' => 24, 'y' => 400, 'w' => 420, 'h' => 120, 'fontSize' => 30, 'highlight' => '#d4ff00'],
                ['id' => 'a2', 'type' => 'shape', 'shape' => 'rect', 'x' => 0, 'y' => 0, 'w' => 468, 'h' => 585, 'fill' => ['type' => 'gradient', 'from' => '#000', 'to' => 'rgba(0,0,0,0)', 'angle' => 0]],
            ],
        ];
    }

    public function test_visual_layouts_keep_their_whole_design(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('layouts.store'), [
                'name' => 'Designed',
                'template' => '<!-- layout-editor:v1 --><div data-layer="a1"><div>:title</div></div>',
                'design' => $this->design(),
                'grayscale' => false,
                'active' => true,
            ])
            ->assertRedirect();

        $layout = Layout::sole();
        $this->assertSame($this->design(), $layout->design);
        $this->assertTrue($layout->isVisual());
    }

    public function test_saving_html_only_clears_the_design(): void
    {
        $layout = Layout::create(['name' => 'D', 'slug' => 'd', 'template' => '<div>:title</div>', 'design' => $this->design()]);

        $this->actingAs(User::factory()->create())
            ->put(route('layouts.update', $layout), ['name' => 'D', 'slug' => 'd', 'template' => '<h1>:title</h1>', 'grayscale' => true, 'active' => true])
            ->assertRedirect();

        $this->assertNull($layout->fresh()->design);
        $this->assertSame('<h1>:title</h1>', $layout->fresh()->template);
    }

    public function test_designs_with_unknown_layer_types_are_refused(): void
    {
        $design = $this->design();
        $design['layers'][0]['type'] = 'script';

        $this->actingAs(User::factory()->create())
            ->post(route('layouts.store'), ['name' => 'Bad', 'template' => '<div>:title</div>', 'design' => $design])
            ->assertSessionHasErrors('design.layers.0.type');
    }

    public function test_layout_images_can_be_uploaded_and_listed(): void
    {
        $dir = public_path('layout-assets/uploads');
        $before = File::isDirectory($dir) ? File::files($dir) : [];
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->post(route('layouts.assets.store'), ['file' => UploadedFile::fake()->image('logo.png', 200, 100)], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('width', 200)
            ->assertJsonPath('height', 100);

        $src = $response->json('src');
        $this->assertMatchesRegularExpression('#^asset:uploads/[a-z0-9]+\.png$#', $src);
        $file = $dir.'/'.basename($src);
        $this->assertFileExists($file);

        $this->actingAs($user)->getJson(route('layouts.assets.index'))->assertOk()->assertJsonFragment(['src' => $src]);

        $this->actingAs($user)
            ->post(route('layouts.assets.store'), ['file' => UploadedFile::fake()->create('evil.svg', 1, 'image/svg+xml')], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        File::delete($file);
        $this->assertCount(count($before), File::isDirectory($dir) ? File::files($dir) : []);
    }
}

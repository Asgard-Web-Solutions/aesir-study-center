<?php

namespace Tests\Feature;

use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ReleaseNotesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_read_the_release_notes(): void
    {
        $this->get(route('whats-new'))
            ->assertOk()
            ->assertSee('A new home for Acolyte Academy')
            ->assertSee('January 2, 2027')
            ->assertSee('<strong>New hosting.</strong>', false);
    }

    public function test_release_notes_are_listed_newest_first(): void
    {
        $directory = storage_path('framework/testing/release-notes');
        File::ensureDirectoryExists($directory);
        File::cleanDirectory($directory);
        File::put($directory.'/2026-03-01-middle.md', "---\ntitle: Middle release\n---\n\nText");
        File::put($directory.'/2025-12-31-oldest.md', "---\ntitle: Oldest release\n---\n\nText");
        File::put($directory.'/2027-02-10-newest.md', "---\ntitle: Newest release\n---\n\nText");
        config(['academy.release_notes_path' => $directory]);

        $this->get(route('whats-new'))
            ->assertOk()
            ->assertSeeInOrder(['Newest release', 'Middle release', 'Oldest release']);

        File::deleteDirectory($directory);
    }

    public function test_footer_links_to_the_release_notes(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('href="'.route('whats-new').'">What\'s New</a>', false);
    }

    public function test_maintenance_page_links_to_discord_and_the_release_notes(): void
    {
        $this->mock(MaintenanceMode::class, function ($mock) {
            $mock->shouldReceive('active')->andReturnTrue();
            $mock->shouldReceive('data')->andReturn([]);
        });

        $this->get(route('whats-new'))
            ->assertStatus(503)
            ->assertSee('ACADEMY MAINTENANCE')
            ->assertSee('href="'.config('academy.discord_url').'" class="link link-primary"', false)
            ->assertSee('href="'.route('whats-new').'" class="link link-primary"', false);
    }
}

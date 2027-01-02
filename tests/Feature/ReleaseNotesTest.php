<?php

namespace Tests\Feature;

use App\Actions\ReleaseNotes\GetReleaseNotes;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use UnexpectedValueException;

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
        $this->useNotes([
            '2026-03-01-middle.md' => "---\ntitle: Middle release\n---\n\nText",
            '2025-12-31-oldest.md' => "---\ntitle: Oldest release\n---\n\nText",
            '2027-02-10-newest.md' => "---\ntitle: Newest release\n---\n\nText",
        ]);

        $this->get(route('whats-new'))
            ->assertOk()
            ->assertSeeInOrder(['Newest release', 'Middle release', 'Oldest release']);
    }

    public function test_titles_are_escaped_once(): void
    {
        $this->useNotes(['2027-01-02-a.md' => "---\ntitle: Bugs & <fixes>: what's new\n---\nText"]);

        $this->get(route('whats-new'))
            ->assertOk()
            ->assertSee(e("Bugs & <fixes>: what's new"), false)
            ->assertDontSee('&amp;amp;', false)
            ->assertDontSee('<fixes>', false);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function untidyNotes(): array
    {
        return [
            'extra key' => ["---\ndate: 2027-01-02\ntitle: Tidy\n---\nBody", 'Tidy'],
            'trailing space after the fence' => ["---\ntitle: Tidy\n---  \nBody", 'Tidy'],
            'byte order mark and CRLF' => ["\u{FEFF}---\r\ntitle: Tidy\r\n---\r\nBody", 'Tidy'],
            'quoted title' => ["---\ntitle: \"Tidy\"\n---\nBody", 'Tidy'],
            'quotes inside the title' => ["---\ntitle: The \"new\"\n---\nBody", 'The "new"'],
            'no title' => ["---\ndate: 2027-01-02\n---\nBody", 'Some Name'],
            'no front matter' => ['Body', 'Some Name'],
        ];
    }

    #[DataProvider('untidyNotes')]
    public function test_untidy_front_matter_is_tolerated(string $contents, string $title): void
    {
        $this->useNotes(['2027-01-02-some-name.md' => $contents]);

        $note = GetReleaseNotes::execute()->sole();

        $this->assertSame($title, $note['title']);
        $this->assertSame("<p>Body</p>\n", $note['html']);
    }

    public function test_front_matter_without_a_body_is_not_shown(): void
    {
        $this->useNotes(['2027-01-02-some-name.md' => "---\ntitle: Tidy\n---"]);

        $note = GetReleaseNotes::execute()->sole();

        $this->assertSame('Tidy', $note['title']);
        $this->assertSame('', $note['html']);
    }

    public function test_a_note_with_an_impossible_date_is_reported_and_skipped(): void
    {
        Exceptions::fake();
        $this->useNotes(['2027-13-45-never.md' => 'Text']);

        $this->assertCount(0, GetReleaseNotes::execute());

        Exceptions::assertReported(UnexpectedValueException::class);
    }

    public function test_every_published_note_has_a_clean_title_and_valid_date(): void
    {
        $files = File::glob(resource_path('release-notes').'/*.md');
        $notes = GetReleaseNotes::execute();

        $this->assertCount(count($files), $notes, 'A note was ignored: check its file name and date.');

        foreach ($notes as $note) {
            $this->assertMatchesRegularExpression('/\A[^\s"\'].*\z/', $note['title']);
            $this->assertStringNotContainsString('title:', $note['html']);
            $this->assertNotSame('', trim($note['html']));
        }
    }

    /**
     * @param  array<string, string>  $notes
     */
    private function useNotes(array $notes): void
    {
        $directory = storage_path('framework/testing/release-notes');
        File::ensureDirectoryExists($directory);
        File::cleanDirectory($directory);

        foreach ($notes as $name => $contents) {
            File::put($directory.'/'.$name, $contents);
        }

        config(['academy.release_notes_path' => $directory]);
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

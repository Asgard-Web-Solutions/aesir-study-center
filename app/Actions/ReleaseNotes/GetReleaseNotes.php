<?php

namespace App\Actions\ReleaseNotes;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use UnexpectedValueException;

class GetReleaseNotes
{
    /**
     * Read the release notes, newest first.
     *
     * One markdown file per release, named YYYY-MM-DD-short-name.md, starting with:
     *
     * ---
     * title: The title of the release
     * ---
     *
     * @return Collection<int, array{date: Carbon, title: string, html: string}>
     */
    public static function execute(): Collection
    {
        $pattern = config('academy.release_notes_path').'/[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]-*.md';

        return collect(File::glob($pattern))
            ->sortDesc()
            ->map(fn (string $path): ?array => self::parse($path))
            ->filter()
            ->values();
    }

    /**
     * @return array{date: Carbon, title: string, html: string}|null
     */
    private static function parse(string $path): ?array
    {
        $filename = basename($path, '.md');
        [$year, $month, $day] = array_map('intval', explode('-', $filename));

        if (! checkdate($month, $day, $year)) {
            report(new UnexpectedValueException("Release note {$filename} has an impossible date and was skipped."));

            return null;
        }

        $body = str_replace("\r\n", "\n", Str::chopStart(File::get($path), "\u{FEFF}"));
        $title = Str::headline(substr($filename, 11));

        if (preg_match('/\A---[ \t]*\n(.*?)^---[ \t]*$(.*)\z/ms', $body, $matches)) {
            [, $frontMatter, $body] = $matches;

            if (preg_match('/^title:[ \t]*(.*\S)/m', $frontMatter, $line)) {
                $title = preg_replace('/\A(["\'])(.*)\1\z/', '$2', $line[1]);
            }
        }

        return [
            'date' => Carbon::create($year, $month, $day),
            'title' => $title,
            'html' => Str::markdown($body),
        ];
    }
}

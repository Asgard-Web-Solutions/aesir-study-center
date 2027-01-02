<?php

namespace App\Actions\ReleaseNotes;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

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
            ->map(function (string $path): array {
                $filename = basename($path, '.md');
                $body = File::get($path);
                $title = Str::headline(substr($filename, 11));

                if (preg_match('/\A---\R\s*title:\s*(.+?)\s*\R---\R(.*)\z/s', $body, $matches)) {
                    [, $title, $body] = $matches;
                }

                return [
                    'date' => Carbon::createFromFormat('Y-m-d', substr($filename, 0, 10)),
                    'title' => $title,
                    'html' => Str::markdown($body),
                ];
            })
            ->values();
    }
}

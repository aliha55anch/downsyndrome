<?php

namespace App\Services;

use App\Models\Activity;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** Retrieves only curated project information and public, published activity content. */
class ChatbotKnowledgeService
{
    private const STOP_WORDS = [
        'a', 'about', 'an', 'and', 'are', 'can', 'do', 'does', 'for', 'from', 'how', 'i',
        'in', 'is', 'it', 'me', 'my', 'of', 'on', 'or', 'our', 'the', 'this', 'to', 'we',
        'what', 'when', 'where', 'which', 'who', 'with', 'you', 'your',
    ];

    public function retrieve(string $question, int $limit = 4): array
    {
        $queryTerms = $this->terms($question);
        if ($queryTerms === []) return [];

        $ranked = collect($this->curatedDocuments())
            ->map(function (array $document) use ($queryTerms): array {
                $bodyTerms = array_count_values($this->terms($document['title'].' '.$document['content']));
                $matched = array_values(array_filter($queryTerms, fn (string $term): bool => isset($bodyTerms[$term])));
                $titleTerms = $this->terms($document['title']);
                $titleMatches = count(array_intersect($queryTerms, $titleTerms));
                $document['score'] = count($matched) + ($titleMatches * 1.5);
                $document['matches'] = count($matched);

                return $document;
            })
            ->filter(fn (array $document): bool => $document['matches'] > 0)
            ->sortByDesc('score')
            ->take($limit)
            ->values();

        return $ranked->map(fn (array $document): array => [
            'title' => $document['title'],
            'content' => Str::limit($document['content'], 9000, ''),
            'url' => $document['url'],
            'score' => $document['score'],
        ])->all();
    }

    private function curatedDocuments(): array
    {
        $documents = [];
        $directory = resource_path('chatbot-knowledge');

        if (File::isDirectory($directory)) {
            foreach (File::files($directory) as $file) {
                if (strtolower($file->getExtension()) !== 'md') continue;
                $contents = trim((string) File::get($file->getPathname()));
                $title = preg_match('/^#\s+(.+)$/m', $contents, $match) ? trim($match[1]) : pathinfo($file->getFilename(), PATHINFO_FILENAME);
                $url = preg_match('/^Link:\s*(\/[^\s]*)\s*$/m', $contents, $match) ? $match[1] : route('about');
                $content = preg_replace('/^#\s+.+$|^Link:\s*.+$/m', '', $contents) ?? $contents;
                $documents[] = ['title' => $title, 'content' => trim($content), 'url' => $url];
            }
        }

        Activity::published()
            ->with([
                'sections' => fn ($query) => $query->whereNull('lesson_id'),
                'lessons.sections',
            ])
            ->orderBy('id')
            ->get()
            ->each(function (Activity $activity) use (&$documents): void {
                $parts = [
                    $activity->title,
                    $activity->short_description,
                    $activity->detailed_description,
                    $activity->age_group,
                    $activity->development_area,
                    $activity->learning_objective,
                    $activity->materials,
                    $activity->instructions,
                    $activity->parent_tips,
                    $activity->disclaimer,
                ];

                foreach ($activity->content_blocks ?? [] as $block) {
                    $parts[] = $this->publicText($block);
                }
                foreach ($activity->sections as $section) {
                    $parts[] = $section->title;
                    $parts[] = $this->publicText($section->content ?? []);
                }
                foreach ($activity->lessons as $lesson) {
                    $parts[] = $lesson->title;
                    $parts[] = $lesson->description;
                    foreach ($lesson->sections as $section) {
                        $parts[] = $section->title;
                        $parts[] = $this->publicText($section->content ?? []);
                    }
                }

                $documents[] = [
                    'title' => 'Activity: '.$activity->title,
                    'content' => trim(implode("\n", array_filter($parts, fn ($part) => is_string($part) && trim($part) !== ''))),
                    'url' => '/activities/'.$activity->id,
                ];
            });

        return $documents;
    }

    private function publicText(mixed $value, ?string $key = null): string
    {
        if ($key !== null && preg_match('/(?:^|_)(?:id|path|url|file|token|secret)(?:$|_)/i', $key)) return '';

        if (is_array($value)) {
            $parts = [];
            foreach ($value as $childKey => $childValue) {
                $part = $this->publicText($childValue, is_string($childKey) ? $childKey : null);
                if ($part !== '') $parts[] = $part;
            }

            return implode("\n", $parts);
        }

        if (! is_string($value) || trim($value) === '') return '';
        $text = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $value) ?? $value;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    private function terms(string $text): array
    {
        preg_match_all('/[\pL\pN]{3,}/u', Str::lower($text), $matches);

        return array_values(array_unique(array_filter(
            $matches[0] ?? [],
            fn (string $term): bool => ! in_array($term, self::STOP_WORDS, true),
        )));
    }
}

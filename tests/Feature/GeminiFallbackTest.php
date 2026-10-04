<?php

namespace Tests\Feature;

use App\Models\Submission;
use App\Services\GeminiEvaluationService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiFallbackTest extends TestCase
{
    public function test_it_retries_with_an_alternate_api_key_when_quota_is_exceeded(): void
    {
        config([
            'services.gemini.key' => 'primary-key',
            'services.gemini.key_1' => 'alt-key-1',
            'services.gemini.key_2' => 'alt-key-2',
            'services.gemini.model' => 'gemini-2.5-flash',
        ]);

        $keys = [];

        Http::fake(function ($request) use (&$keys) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $key = $query['key'] ?? null;
            $keys[] = $key;

            if ($key === 'primary-key') {
                return Http::response([
                    'error' => ['message' => 'You exceeded your current quota'],
                ], 429);
            }

            return Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => "Đây là kết quả đánh giá:\n".json_encode([
                                    'total_score' => 88,
                                    'rubric_scores' => [
                                        'content' => ['clarity' => 12, 'evidence' => 13, 'originality' => 8, 'note' => 'Good'],
                                        'strategy' => ['rebuttal' => 12, 'clash' => 8, 'time_management' => 5, 'note' => 'Great'],
                                        'style' => ['body_language' => 8, 'voice_delivery' => 9, 'academic_language' => 9, 'note' => 'Strong'],
                                    ],
                                    'judge_score_note' => 'Strong presentation',
                                    'strengths' => ['Clear structure'],
                                    'improvements' => ['Use more examples'],
                                    'critical_error' => 'None',
                                    'diagnosis' => ['content' => 4, 'strategy' => 4, 'delivery' => 5, 'rebuttal' => 4, 'level' => 'Developing'],
                                    'coaching_plan' => ['week_1_2' => 'Practice', 'week_3' => 'Refine', 'week_4' => 'Review'],
                                ])."\nHoàn tất."],
                            ],
                        ],
                    ],
                ],
            ], 200);
        });

        $submission = new Submission([
            'title' => 'Sample YouTube speech',
            'youtube_url' => 'https://www.youtube.com/watch?v=example',
        ]);

        $result = app(GeminiEvaluationService::class)->evaluate($submission);

        $this->assertSame(88, $result['total_score']);
        $this->assertSame(['primary-key', 'primary-key', 'primary-key', 'primary-key', 'alt-key-1'], $keys);
    }

    public function test_it_sends_youtube_video_data_with_gemini_rest_field_names_and_falls_back_after_quota(): void
    {
        config([
            'services.gemini.key' => 'video-key-1',
            'services.gemini.key_1' => 'video-key-2',
            'services.gemini.key_2' => 'video-key-3',
            'services.gemini.model' => 'gemini-2.5-flash',
        ]);

        $keys = [];

        Http::fake(function ($request) use (&$keys) {
            if (str_contains($request->url(), 'youtube.com/oembed')) {
                return Http::response([
                    'title' => 'Student speech',
                    'author_name' => 'School channel',
                ], 200);
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $key = $query['key'] ?? null;
            $keys[] = $key;

            if ($key === 'video-key-1') {
                return Http::response(['error' => ['message' => 'You exceeded your current quota']], 429);
            }

            if ($key === 'video-key-2') {
                return Http::response(['error' => ['message' => 'Invalid request']], 400);
            }

            return Http::response([
                'steps' => [[
                    'type' => 'model_output',
                    'content' => [[
                        'type' => 'text',
                        'text' => json_encode(['title' => 'Speech', 'student_name' => 'Alex']),
                    ]],
                ]],
            ], 200);
        });

        $url = 'https://www.youtube.com/watch?v=example';
        $result = app(GeminiEvaluationService::class)->inspectYoutube($url);

        $this->assertSame(['video-key-1', 'video-key-2', 'video-key-3'], $keys);
        $this->assertSame('Alex', $result['student_name']);
        Http::assertSent(fn ($request) => str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/interactions')
            && data_get($request->data(), 'input.1.type') === 'video'
            && data_get($request->data(), 'input.1.uri') === $url
            && data_get($request->data(), 'store') === false);
    }
}

<?php
declare(strict_types=1);

namespace App\Services;

final class MetadataExtractor
{
    public static function parseFilename(string $filename): array
    {
        $base = pathinfo($filename, PATHINFO_FILENAME);
        $cleanTitle = trim((string)preg_replace('/[_-]+/', ' ', $base));
        $lower = strtolower($base);

        $syllabusCode = null;
        $examYear = null;
        $examSession = null;
        $paperNumber = null;
        $paperVariant = null;
        $typeSlug = null;
        $boardSlug = null;

        if (str_contains($lower, 'zimsec')) {
            $boardSlug = 'zimsec';
        } elseif (str_contains($lower, 'cambridge') || str_contains($lower, 'igcse') || preg_match('/\b\d{4}_[smw]\d{2}_/', $lower)) {
            $boardSlug = 'cambridge';
        }

        if (preg_match('/\b(\d{4})_([smw])(\d{2})_(qp|ms|er|gt|in|ci|sy)_?(\d{1,2})?/i', $base, $m)) {
            $syllabusCode = $m[1];
            $examSession = match (strtolower($m[2])) {
                's' => 'May/June',
                'w' => 'Oct/Nov',
                'm' => 'Feb/March',
                default => null,
            };
            $yr = (int)$m[3];
            $examYear = $yr >= 80 ? 1900 + $yr : 2000 + $yr;
            $typeSlug = match (strtolower($m[4])) {
                'qp' => 'past-papers',
                'ms' => 'marking-schemes',
                'er' => 'examiner-reports',
                'sy' => 'syllabuses',
                'in', 'ci' => 'practical-materials',
                default => null,
            };
            if (!empty($m[5])) {
                $paperVariant = $m[5];
                $paperNumber = 'Paper ' . substr($m[5], 0, 1);
            }
            $boardSlug = $boardSlug ?? 'cambridge';
        }

        if ($examYear === null && preg_match('/\b(199\d|20[0-3]\d)\b/', $base, $ym)) {
            $examYear = (int)$ym[1];
        }

        if ($syllabusCode === null && preg_match_all('/\b(\d{4})\b/', $base, $cm)) {
            foreach ($cm[1] as $candidate) {
                $num = (int)$candidate;
                if ($num !== $examYear && ($num < 1980 || $num > 2035)) {
                    $syllabusCode = $candidate;
                    break;
                }
            }
        }

        if ($examSession === null) {
            if (preg_match('/\b(june|may\/?june|s\d{2})\b/i', $lower)) {
                $examSession = 'May/June';
            } elseif (preg_match('/\b(nov|november|oct\/?nov|w\d{2})\b/i', $lower)) {
                $examSession = 'Oct/Nov';
            } elseif (preg_match('/\b(march|feb\/?march|m\d{2})\b/i', $lower)) {
                $examSession = 'Feb/March';
            }
        }

        if ($paperNumber === null && preg_match('/\b(?:paper|p)[\s_-]?(\d)\b/i', $base, $pm)) {
            $paperNumber = 'Paper ' . $pm[1];
        }

        if ($typeSlug === null) {
            if (preg_match('/\b(marking[\s_-]?scheme|mark[\s_-]?scheme|ms)\b/i', $lower)) {
                $typeSlug = 'marking-schemes';
            } elseif (preg_match('/\b(examiner[\s_-]?report|er)\b/i', $lower)) {
                $typeSlug = 'examiner-reports';
            } elseif (preg_match('/\b(syllabus|syllabi)\b/i', $lower)) {
                $typeSlug = 'syllabuses';
            } elseif (preg_match('/\b(textbook|coursebook)\b/i', $lower)) {
                $typeSlug = 'textbooks';
            } elseif (preg_match('/\b(revision[\s_-]?notes|notes)\b/i', $lower)) {
                $typeSlug = 'revision-notes';
            } elseif (preg_match('/\b(specimen)\b/i', $lower)) {
                $typeSlug = 'specimen-papers';
            } elseif (preg_match('/\b(worksheet)\b/i', $lower)) {
                $typeSlug = 'worksheets';
            } elseif (preg_match('/\b(past[\s_-]?paper|question[\s_-]?paper|qp|paper[\s_-]?\d)\b/i', $lower)) {
                $typeSlug = 'past-papers';
            }
        }

        return [
            'title' => ucwords($cleanTitle),
            'syllabus_code' => $syllabusCode,
            'exam_year' => $examYear,
            'exam_session' => $examSession,
            'paper_number' => $paperNumber,
            'paper_variant' => $paperVariant,
            'type_slug' => $typeSlug,
            'board_slug' => $boardSlug,
        ];
    }
}

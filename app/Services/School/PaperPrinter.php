<?php

namespace App\Services\School;

use App\Models\PaperSection;
use App\Models\QuestionPaper;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Lays a paper out for printing, for one set (A, B or C), together with that set's answer key.
 *
 * Set A is the paper as written. Sets B and C put the multiple-choice questions, and their options,
 * in another order so neighbours can't copy; the order is fixed for a paper and set, so printing
 * set B again gives the same paper and the same key. Column B of a matching question is always mixed.
 */
class PaperPrinter
{
    /**
     * @return array{sections: list<array<string, mixed>>, key: list<array<string, mixed>>, labels: list<string>}
     */
    public function build(QuestionPaper $paper, string $set = 'A'): array
    {
        $paper->loadMissing('sections.questions');
        $labels = $paper->isUrdu() ? ['الف', 'ب', 'ج', 'د', 'ہ', 'و', 'ز', 'ح'] : ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'];
        $number = 0;
        $sections = [];
        $key = [];

        foreach ($paper->sections as $section) {
            $questions = $section->questions->values()->all();
            if ($set !== 'A' && $section->questions->every(fn ($q) => $q->type === 'mcq')) {
                $questions = $this->random($paper, $set, 's'.$section->id)->shuffleArray($questions);
            }

            $rows = [];
            foreach ($questions as $q) {
                $number++;
                $row = ['q' => $q, 'number' => $number];

                if ($q->type === 'mcq') {
                    // Keep each option's place as written ('index'), so a choice on any set maps back to it.
                    $options = [];
                    foreach ($q->options ?? [] as $index => $o) {
                        if (trim(strip_tags($o['html'] ?? '', '<img>')) !== '' || ! empty($o['correct'])) {
                            $options[] = $o + ['index' => $index];
                        }
                    }
                    if ($set !== 'A') {
                        $options = $this->random($paper, $set, 'q'.$q->id)->shuffleArray($options);
                    }
                    $row['options'] = array_map(fn ($o, $i) => ['label' => $labels[$i] ?? (string) ($i + 1), 'html' => $o['html'], 'correct' => ! empty($o['correct']), 'index' => $o['index']], $options, array_keys($options));
                    $right = collect($row['options'])->firstWhere('correct', true);
                    $key[] = ['number' => $number, 'type' => 'mcq', 'answer' => $right ? '('.$right['label'].')' : '—', 'detail' => $right['html'] ?? '', 'marks' => (float) $q->marks];
                } elseif ($q->type === 'matching') {
                    $pairs = array_values(array_filter($q->options ?? [], fn ($p) => ($p['left'] ?? '') !== '' || ($p['right'] ?? '') !== ''));
                    $right = $this->random($paper, $set, 'm'.$q->id)->shuffleArray(array_keys($pairs));
                    $row['left'] = array_map(fn ($p, $i) => ['label' => (string) ($i + 1), 'text' => $p['left']], $pairs, array_keys($pairs));
                    $letter = fn (int $pos) => $paper->isUrdu() ? (PaperSection::LETTERS_UR[$pos] ?? (string) ($pos + 1)) : chr(65 + $pos);
                    $row['right'] = array_map(fn ($idx, $pos) => ['label' => $letter($pos), 'text' => $pairs[$idx]['right']], $right, array_keys($right));
                    $answer = collect($pairs)->keys()->map(fn ($i) => ($i + 1).($paper->isUrdu() ? ' = ' : ' → ').$letter(array_search($i, $right, true)))->join(', ');
                    $key[] = ['number' => $number, 'type' => 'matching', 'answer' => $answer, 'detail' => '', 'marks' => (float) $q->marks];
                } elseif ($q->type === 'true_false') {
                    $key[] = ['number' => $number, 'type' => 'true_false', 'answer' => ['true' => 'True', 'false' => 'False'][$q->answer] ?? '—', 'detail' => '', 'marks' => (float) $q->marks];
                } else {
                    $key[] = ['number' => $number, 'type' => $q->type, 'answer' => null, 'detail' => (string) $q->answer, 'marks' => (float) $q->marks];
                }

                $rows[] = $row;
            }

            $sections[] = ['section' => $section, 'questions' => $rows, 'summary' => $this->summary($section, $paper->isUrdu())];
        }

        return ['sections' => $sections, 'key' => $key, 'labels' => $labels];
    }

    /** "10 × 1 = 10", "Attempt any 8: 8 × 2 = 16", or just the total when marks differ. */
    public function summary(PaperSection $section, bool $urdu = false): string
    {
        $marks = $section->questions->pluck('marks')->map(fn ($m) => (float) $m);
        $max = $section->maxMarks();
        $count = $section->attempt ?: $marks->count();
        $each = $marks->unique()->count() === 1 ? $marks->first() : null;
        $fmt = fn ($n) => rtrim(rtrim(number_format($n, 2), '0'), '.');

        $text = $each !== null && $count > 0 ? "{$count} × {$fmt($each)} = {$fmt($max)}" : $fmt($max).($urdu ? ' نمبر' : ' marks');

        if (! $section->attempt) {
            return $text;
        }

        return $urdu ? "کوئی سے {$section->attempt} سوال حل کریں ({$marks->count()} میں سے): {$text}" : "Attempt any {$section->attempt} of {$marks->count()}: {$text}";
    }

    protected function random(QuestionPaper $paper, string $set, string $what): Randomizer
    {
        return new Randomizer(new Mt19937(crc32($paper->id.'|'.$set.'|'.$what)));
    }
}

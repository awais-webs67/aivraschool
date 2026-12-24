<?php

namespace App\Support;

use App\Models\School;

/**
 * Which parts of Skooline a school uses.
 *
 * The core is what the school management diagram is about and is always on (when the plan has it):
 * admissions, students and families, attendance, diary, announcements, messages, fees, expenses,
 * reports and staff. Everything else is an optional feature the principal switches on under
 * School setup → Features, so a school that doesn't use, say, class observations never sees them.
 */
class SchoolFeatures
{
    /** key => [name, what it is for, on for a new school?] */
    public const OPTIONAL = [
        'exams' => ['Exams & report cards', 'Exams, marks entry, results, positions and report cards. Parents see results.', true],
        'timetable' => ['Timetable', 'Class and teacher timetables, and substitutes when a teacher is away.', false],
        'question_papers' => ['Question papers', 'Teachers write papers with answer keys; you approve and print them. Needs Exams.', false],
        'certificates' => ['Certificates & ID cards', 'Leaving and character certificates, and student ID cards.', false],
        'discipline' => ['Discipline', 'Merits and discipline records for students.', false],
        'observations' => ['Class observations', 'Notes from classroom visits for teacher feedback.', false],
        'front_office' => ['Front office', 'Visitor log and complaints at the front desk.', false],
        'ai' => ['AI assistant', 'Ask questions about your school\'s records. Needs AI in your plan.', false],
    ];

    /** Feature that needs another feature on, e.g. question papers need exams. */
    public const NEEDS = ['question_papers' => 'exams'];

    /** @return list<string> the optional features this school has on */
    public static function enabled(?School $school = null): array
    {
        $school ??= current_school();
        if (! $school) {
            return [];
        }
        $saved = $school->setting('features');

        return is_array($saved) ? array_values(array_intersect(array_keys(self::OPTIONAL), $saved)) : self::defaults();
    }

    public static function on(string $feature, ?School $school = null): bool
    {
        if (! isset(self::OPTIONAL[$feature])) {
            return true; // core
        }
        $enabled = self::enabled($school);
        $needs = self::NEEDS[$feature] ?? null;

        return in_array($feature, $enabled, true) && ($needs === null || in_array($needs, $enabled, true));
    }

    /** @return list<string> */
    public static function defaults(): array
    {
        return array_keys(array_filter(self::OPTIONAL, fn ($f) => $f[2]));
    }

    /** @param  list<string>  $features */
    public static function save(School $school, array $features): void
    {
        $school->putSettings(['features' => array_values(array_intersect(array_keys(self::OPTIONAL), $features))]);
    }
}

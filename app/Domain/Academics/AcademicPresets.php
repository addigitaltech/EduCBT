<?php

namespace App\Domain\Academics;

/**
 * Starting points offered in the setup wizard. They are data a school can pick,
 * rename or ignore: nothing here is a default, and no class or subject name is
 * required anywhere in the application.
 */
final class AcademicPresets
{
    /**
     * @return array<string, array{label: string, levels: array<string, list<string>>}>
     */
    public static function classStructures(): array
    {
        return [
            'secondary' => [
                'label' => 'Secondary school (JSS 1 to SS 3)',
                'levels' => [
                    'Junior Secondary' => ['JSS 1', 'JSS 2', 'JSS 3'],
                    'Senior Secondary' => ['SS 1', 'SS 2', 'SS 3'],
                ],
            ],
            'primary' => [
                'label' => 'Primary school (Primary 1 to 6)',
                'levels' => [
                    'Primary' => ['Primary 1', 'Primary 2', 'Primary 3', 'Primary 4', 'Primary 5', 'Primary 6'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, array{label: string, subjects: list<string>}>
     */
    public static function subjectSets(): array
    {
        return [
            'secondary_core' => [
                'label' => 'Common secondary subjects',
                'subjects' => [
                    'English Language', 'Mathematics', 'Basic Science', 'Basic Technology', 'Social Studies',
                    'Civic Education', 'Computer Studies', 'Agricultural Science', 'Home Economics',
                    'Christian Religious Studies', 'Islamic Religious Studies', 'Physical and Health Education',
                    'Cultural and Creative Arts', 'Business Studies',
                ],
            ],
            'senior_sciences' => [
                'label' => 'Common senior subjects',
                'subjects' => ['Physics', 'Chemistry', 'Biology', 'Further Mathematics', 'Economics', 'Government', 'Literature in English', 'Geography', 'Financial Accounting', 'Commerce'],
            ],
        ];
    }
}

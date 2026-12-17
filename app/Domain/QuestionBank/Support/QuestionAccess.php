<?php

namespace App\Domain\QuestionBank\Support;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\School\Models\StaffProfile;
use App\Domain\School\Models\TeachingAssignment;
use App\Support\Profile\Profile;
use Illuminate\Database\Eloquent\Builder;

/**
 * Decides which questions a person may see and change. Enforced in the query, on the
 * server, for every list, search, export and individual page.
 *
 * See:   "questions.view_all" sees everything. Otherwise (a teacher) a person sees the
 *        questions they wrote, plus approved questions in subjects they are assigned to
 *        this session.
 * Edit:  needs "questions.manage". Central-origin questions are read-only in a school
 *        (use "Make my own copy"). Archived questions and questions waiting for review
 *        are not edited. "questions.manage_all" widens this from your own questions to any.
 */
final class QuestionAccess
{
    /** @param Builder<Question> $query @return Builder<Question> */
    public function scope(Builder $query, User $user): Builder
    {
        if ($user->can('questions.view_all')) {
            return $query;
        }

        if (! $user->can('questions.view')) {
            return $query->whereRaw('1 = 0');
        }

        $subjectIds = $this->assignedSubjectIds($user);

        return $query->where(function (Builder $any) use ($user, $subjectIds): void {
            $any->where('created_by', $user->getKey());

            if ($subjectIds !== []) {
                $any->orWhere(function (Builder $assigned) use ($subjectIds): void {
                    $assigned->whereIn('subject_id', $subjectIds)->whereNotNull('approved_version_id');
                });
            }
        });
    }

    public function canView(User $user, Question $question): bool
    {
        return $this->scope(Question::query()->whereKey($question->getKey()), $user)->exists();
    }

    /** Subjects the person may choose when writing a question. Null means every subject. */
    public function writableSubjectIds(User $user): ?array
    {
        if (! $user->can('questions.manage')) {
            return [];
        }

        if ($user->can('questions.manage_all') || ! Profile::current()->isSchool()) {
            return null;
        }

        return $this->assignedSubjectIds($user);
    }

    /** May this person change the question at all (ignoring what state it is in)? */
    public function canManage(User $user, Question $question): bool
    {
        if (! $user->can('questions.manage')) {
            return false;
        }

        if ($question->isCentralOrigin() && Profile::current()->isSchool()) {
            return false;
        }

        return $user->can('questions.manage_all') || $question->created_by === $user->getKey();
    }

    /** May this person edit the question right now? Not while archived or waiting for review. */
    public function canEdit(User $user, Question $question): bool
    {
        return $this->canManage($user, $question)
            && ! in_array($question->status, [Question::ARCHIVED, Question::IN_REVIEW], true);
    }

    /** A school can make its own editable copy of a question that came from the central bank. */
    public function canFork(User $user, Question $question): bool
    {
        return $question->isCentralOrigin()
            && Profile::current()->isSchool()
            && $question->approved_version_id !== null
            && $user->can('questions.manage')
            && $this->canView($user, $question);
    }

    /** @return list<int> */
    private function assignedSubjectIds(User $user): array
    {
        if (! Profile::current()->isSchool()) {
            return [];
        }

        $session = AcademicSession::active();
        $profile = StaffProfile::query()->where('user_id', $user->getKey())->first();

        if ($session === null || $profile === null) {
            return [];
        }

        return TeachingAssignment::query()
            ->where('staff_id', $profile->id)
            ->where('session_id', $session->id)
            ->whereNotNull('subject_id')
            ->pluck('subject_id')
            ->unique()
            ->values()
            ->all();
    }
}

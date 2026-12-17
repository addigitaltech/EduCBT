<?php

namespace App\Domain\QuestionBank\Models;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionReview extends Model
{
    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const CHANGES_REQUESTED = 'changes_requested';

    public $timestamps = false;

    protected $table = 'question_reviews';

    protected $fillable = ['question_id', 'version_id', 'actor_id', 'decision', 'note', 'decided_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}

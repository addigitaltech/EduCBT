<?php

namespace App\Domain\Exams\Models;

use Illuminate\Database\Eloquent\Model;

class ExamActivityLog extends Model
{
    public $timestamps = false;

    /** Events a browser may report. The rest are written by the server. */
    public const CLIENT_EVENTS = ['focus_lost', 'focus_regained', 'fullscreen_exit', 'connection_lost', 'connection_restored', 'warning_shown'];

    protected $table = 'exam_activity_logs';

    protected $fillable = ['attempt_id', 'client_event_id', 'occurred_at', 'client_time', 'event_type', 'payload_json'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'client_time' => 'datetime', 'payload_json' => 'array'];
    }
}

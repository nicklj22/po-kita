<?php

namespace App\Models;

use App\Enums\ReportStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property int $store_id
 * @property int|null $batch_id
 * @property string $reporter_contact
 * @property string $reason
 * @property ReportStatus $status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['batch_id', 'reporter_contact', 'reason'])]
class Report extends Model
{
    /** @use HasFactory<ReportFactory> */
    use HasFactory;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => ReportStatus::Open->value,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ReportStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function updateStatus(ReportStatus $status): void
    {
        DB::transaction(function () use ($status) {
            $fresh = self::query()->lockForUpdate()->findOrFail($this->id);
            $this->setRawAttributes($fresh->getAttributes(), sync: true);

            if (! $this->status->canMoveTo($status)) {
                throw ValidationException::withMessages([
                    'status' => __('A report that is :from cannot be marked :to.', [
                        'from' => strtolower($this->status->label()),
                        'to' => strtolower($status->label()),
                    ]),
                ]);
            }

            $this->status = $status;
            $this->save();
        });
    }
}

<?php

namespace App\Audit;

use App\Audit\Exceptions\ImmutableActivity;
use App\Enums\AuditAction;
use App\Enums\AuditSubject;
use App\Support\Money;
use App\Support\Quantity;
use App\Tenancy\BelongsToWorkshop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One entry of a workshop's activity log: who did what to which record, with the
 * changed fields before and after. Written only by ActivityRecorder and never
 * changed afterwards (the model refuses it, and so does a trigger on PostgreSQL).
 *
 * Actor and subject are snapshots (name and label at the time), so the history
 * still reads correctly after a member leaves or a part is renamed.
 *
 * @property int $id
 * @property int $workshop_id
 * @property int|null $user_id
 * @property string|null $user_name
 * @property AuditAction $action
 * @property AuditSubject $subject_type
 * @property int $subject_id
 * @property string $subject_label
 * @property array{before?: array<string, mixed>, after?: array<string, mixed>} $diff
 * @property Carbon $created_at
 */
class Activity extends Model
{
    use BelongsToWorkshop;

    public const UPDATED_AT = null;

    protected $table = 'activity_log';

    /** Only ActivityRecorder writes entries, with explicit attributes. */
    protected $guarded = ['*'];

    /** Field names shown in Portuguese on the audit screen; others are shown as stored. */
    private const FIELD_LABELS = [
        'name' => 'Nome',
        'type' => 'Tipo',
        'document' => 'CPF/CNPJ',
        'email' => 'E-mail',
        'phone' => 'Telefone',
        'notes' => 'Observações',
        'plate' => 'Placa',
        'brand' => 'Marca',
        'model' => 'Modelo',
        'model_year' => 'Ano',
        'color' => 'Cor',
        'mileage' => 'Quilometragem',
        'sku' => 'SKU',
        'unit' => 'Unidade',
        'price' => 'Preço',
        'cost' => 'Custo',
        'minimum_stock' => 'Estoque mínimo',
        'standard_minutes' => 'Tempo padrão (min)',
        'warranty_days' => 'Garantia (dias)',
        'warranty_km' => 'Garantia (km)',
        'revision_months' => 'Revisão (meses)',
        'revision_km' => 'Revisão (km)',
        'active' => 'Ativo',
        'status' => 'Situação',
        'discount' => 'Desconto',
        'valid_days' => 'Validade (dias)',
        'valid_until' => 'Validade',
        'mechanic_id' => 'Mecânico (id)',
        'complaint' => 'Reclamação do cliente',
        'method' => 'Forma de pagamento',
        'amount' => 'Valor',
        'installments' => 'Parcelas',
        'reason' => 'Motivo',
        'role' => 'Papel',
        'deactivated_at' => 'Desativado em',
        'customer_id' => 'Cliente (id)',
        'vehicle_id' => 'Veículo (id)',
        'description' => 'Descrição',
        'kind' => 'Tipo de item',
        'quantity' => 'Quantidade',
        'unit_price' => 'Preço unitário',
        'approved' => 'Aprovado pelo cliente',
        'part_id' => 'Peça (id)',
        'service_id' => 'Serviço (id)',
        'warranty_until' => 'Garantia até',
        'warranty_until_km' => 'Garantia até (km)',
        'cancelled_at' => 'Cancelada em',
        'cancellation_reason' => 'Motivo do cancelamento',
    ];

    /** numeric(12,3) in the database ("1.500"), shown as a quantity ("1,5"). */
    private const QUANTITY_FIELDS = ['quantity'];

    /** Integer cents in the database, shown as money. */
    private const MONEY_FIELDS = ['price', 'cost', 'discount', 'amount', 'unit_price'];

    /** Shown in place of values a model asks to keep out of the log (personal documents). */
    public const REDACTED = '[oculto]';

    /**
     * Fields that changed, with their value before and after, ready for display.
     *
     * @return list<array{field: string, before: string, after: string}>
     */
    public function changedFields(): array
    {
        $before = $this->diff['before'] ?? [];
        $after = $this->diff['after'] ?? [];
        $rows = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $field) {
            $rows[] = [
                'field' => self::FIELD_LABELS[$field] ?? $field,
                'before' => self::present($field, $before[$field] ?? null),
                'after' => self::present($field, $after[$field] ?? null),
            ];
        }

        return $rows;
    }

    public function actorName(): string
    {
        return $this->user_name ?? 'Sistema';
    }

    /**
     * @param  Builder<Activity>  $query
     */
    public function scopeForSubject(Builder $query, AuditSubject $subject, int $id): void
    {
        $query->where('subject_type', $subject)->where('subject_id', $id);
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw ImmutableActivity::cannot('update'));
        static::deleting(fn (): never => throw ImmutableActivity::cannot('delete'));
    }

    private static function present(string $field, mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => '—',
            is_bool($value) => $value ? 'Sim' : 'Não',
            $value === self::REDACTED => 'alterado (valor oculto)',
            in_array($field, self::MONEY_FIELDS, true) && is_numeric($value) => Money::fromCents((int) $value)->format(),
            in_array($field, self::QUANTITY_FIELDS, true) && is_numeric($value) => Quantity::fromDecimal((string) $value)->format(),
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE),
        };
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => AuditAction::class,
            'subject_type' => AuditSubject::class,
            'subject_id' => 'integer',
            'diff' => 'array',
            'created_at' => 'datetime',
        ];
    }
}

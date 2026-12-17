<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Budget extends Model
{
    use HasFactory;

    protected $fillable = ['couple_id', 'category_id', 'amount', 'month', 'year'];

    public function couple()
    {
        return $this->belongsTo(Couple::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Orçamentos válidos no mês: os do próprio mês ou, se ele não tiver nenhum,
     * os do último mês anterior configurado. Assim os limites continuam valendo
     * nos meses seguintes até alguém mudar algum valor.
     */
    public static function effectiveQuery(int $coupleId, int $year, int $month): Builder
    {
        $source = static::query()
            ->where('couple_id', $coupleId)
            ->where(function (Builder $q) use ($year, $month) {
                $q->where('year', '<', $year)
                    ->orWhere(fn (Builder $q) => $q->where('year', $year)->where('month', '<=', $month));
            })
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->first(['year', 'month']);

        $query = static::query()->where('couple_id', $coupleId);

        if (! $source) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('year', $source->year)->where('month', $source->month);
    }

    /**
     * Grava no mês os orçamentos herdados antes de uma alteração, para que mudar
     * uma categoria não apague os limites das outras naquele mês.
     */
    public static function materializeForMonth(int $coupleId, int $year, int $month): void
    {
        $alreadyHasOwn = static::query()
            ->where('couple_id', $coupleId)
            ->where('year', $year)
            ->where('month', $month)
            ->exists();

        if ($alreadyHasOwn) {
            return;
        }

        foreach (static::effectiveQuery($coupleId, $year, $month)->get() as $inherited) {
            static::create([
                'couple_id' => $coupleId,
                'category_id' => $inherited->category_id,
                'amount' => $inherited->amount,
                'month' => $month,
                'year' => $year,
            ]);
        }
    }
}

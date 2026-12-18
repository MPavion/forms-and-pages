<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/** How much each AI was used each day and roughly what it cost, for the monthly cap (lifted from Martin's Leads). */
class AiUsage extends Model
{
    protected $table = 'ai_usage';

    protected $fillable = ['day', 'provider', 'model', 'calls', 'input_tokens', 'output_tokens', 'cost_micro_usd'];

    /** Adds one call. A counting problem never stops the report. Returns its cost in millionths of a dollar. */
    public static function record(string $provider, string $model, int $input, int $output): int
    {
        $cost = self::costMicroUsd($model, $input, $output);
        try {
            $row = static::firstOrCreate(['day' => now('Europe/London')->toDateString(), 'provider' => $provider, 'model' => $model]);
            $row->newQuery()->whereKey($row->id)->update([
                'calls' => DB::raw('calls + 1'),
                'input_tokens' => DB::raw('input_tokens + '.max(0, $input)),
                'output_tokens' => DB::raw('output_tokens + '.max(0, $output)),
                'cost_micro_usd' => DB::raw('cost_micro_usd + '.$cost),
            ]);
        } catch (Throwable $e) {
            report($e);
        }

        return $cost;
    }

    /** Dollars per million tokens = millionths of a dollar per token. Unknown models use the safe high price. */
    public static function costMicroUsd(string $model, int $input, int $output): int
    {
        [$in, $out] = config('reports.prices')[$model] ?? config('reports.unknown_price');

        return (int) round(max(0, $input) * $in + max(0, $output) * $out);
    }

    /** Pounds spent this calendar month (UK time). */
    public static function spentThisMonthGbp(): float
    {
        $from = now('Europe/London')->startOfMonth()->toDateString();

        return (int) static::where('day', '>=', $from)->sum('cost_micro_usd') / 1_000_000 * (float) config('reports.gbp_per_usd');
    }

    public static function capGbp(): float
    {
        $cap = Setting::get('ai_monthly_cap_gbp');

        return is_numeric($cap) ? (float) $cap : (float) config('reports.default_cap_gbp');
    }

    public static function underCap(): bool
    {
        return self::spentThisMonthGbp() < self::capGbp();
    }
}

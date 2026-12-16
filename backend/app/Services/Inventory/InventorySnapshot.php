<?php

namespace App\Services\Inventory;

use App\Enums\UnitType;
use App\Models\Floor;
use App\Models\FloorRate;
use App\Models\Project;
use App\Models\Unit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class InventorySnapshot
{
    public static function for(Project $project): array
    {
        return Cache::remember(self::key($project), 60, fn () => self::build($project));
    }

    public static function forget(Project $project): void
    {
        $key = self::key($project);

        // После коммита: иначе запрос между сбросом и коммитом закэширует старые данные.
        DB::afterCommit(fn () => Cache::forget($key));
    }

    private static function key(Project $project): string
    {
        return "inventory:{$project->slug}";
    }

    private static function build(Project $project): array
    {
        $floors = Floor::where('project_id', $project->id)->get();
        $apartment = [];
        $commercial = [];
        foreach ($floors->sortByDesc('level') as $floor) {
            if ($floor->plan_key !== null) {
                $apartment[$floor->key] = $floor->rate(UnitType::Apartment);
            } else {
                $commercial[$floor->key] = $floor->rate(UnitType::Commercial);
            }
        }

        $units = Unit::where('project_id', $project->id)->with('floor')->get()
            ->sortBy([fn ($a, $b) => $b->floor->level <=> $a->floor->level, ['position', 'asc']])
            ->map(fn (Unit $u) => [
                'code' => $u->code,
                'type' => $u->type->value,
                'floor' => $u->floor->key,
                'number' => (string) $u->number,
                'layout' => $u->layout_id,
                'area' => (float) $u->area,
                'rooms' => $u->rooms === null ? null : (int) $u->rooms,
                'status' => $u->status->public(),
                'price' => $u->price,
                'deal_type' => $u->deal_type?->value,
                'plan_url' => $u->plan_image ? Storage::disk('public')->url($u->plan_image) : null,
            ])
            ->values()
            ->all();

        $updated = collect([
            Unit::where('project_id', $project->id)->max('updated_at'),
            FloorRate::whereIn('floor_id', $floors->pluck('id'))->max('updated_at'),
            $project->updated_at,
        ])->filter()->map(fn ($d) => $d instanceof \DateTimeInterface ? \Illuminate\Support\Carbon::instance($d) : \Illuminate\Support\Carbon::parse($d))->max();

        return [
            'project' => $project->slug,
            'currency' => 'TJS',
            'updated_at' => $updated?->timezone(config('app.timezone'))->toIso8601String(),
            'installment' => [
                'down_min' => $project->installment_down_min,
                'months' => $project->installment_months,
                'full_pay_discount' => $project->full_pay_discount,
            ],
            'booking_days' => (int) $project->booking_days,
            'rates' => ['apartment' => $apartment, 'commercial' => $commercial],
            'units' => $units,
        ];
    }
}

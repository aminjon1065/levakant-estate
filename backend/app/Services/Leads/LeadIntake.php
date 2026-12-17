<?php

namespace App\Services\Leads;

use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Enums\LeadType;
use App\Enums\Role;
use App\Events\LeadReceived;
use App\Exceptions\ActionRefused;
use App\Models\Lead;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaClick;
use App\Services\Clients\ClientDirectory;
use App\Support\Phone;
use App\Support\SalesAccess;
use Illuminate\Support\Facades\DB;

class LeadIntake
{
    private const UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];

    public function __construct(private ClientDirectory $clients) {}

    /** Заявка с сайта; данные уже проверены API. */
    public function fromSite(array $data): Lead
    {
        $phone = $this->phone($data['phone'] ?? '');
        $name = trim((string) ($data['name'] ?? '')) ?: 'Без имени';
        $unit = $this->unit($data);

        return DB::transaction(function () use ($data, $phone, $name, $unit) {
            $client = $this->clients->findOrCreateLocked($phone, $name, LeadSource::Site);

            $lead = Lead::create([
                'client_id' => $client->id,
                'type' => $data['type'],
                'status' => LeadStatus::New,
                'source' => LeadSource::Site,
                'name' => $name,
                'phone' => $phone,
                'comment' => $data['comment'] ?? null,
                'unit_id' => $unit?->id,
                'unit_code' => $unit?->code ?? ($data['unit_code'] ?? null),
                'layout' => $data['layout'] ?? $unit?->layout_id,
                'floor' => $data['floor'] ?? null,
                'visit_at' => $data['visit_at'] ?? null,
                'page' => $data['page'] ?? null,
                'referrer' => $data['referrer'] ?? null,
                'ym_uid' => $data['ym_uid'] ?? null,
                'ga_cid' => $data['ga_cid'] ?? null,
            ] + array_intersect_key($data, array_flip(self::UTM)));

            LeadReceived::dispatch($lead);

            return $lead;
        });
    }

    /** Заявка, заведённая вручную: разговор с клиентом уже идёт. */
    public function manual(array $data, User $by): Lead
    {
        $source = $data['source'];
        if ($source === LeadSource::Site) {
            throw new ActionRefused('Источник «Сайт» вручную не выбирается.');
        }
        if (! in_array($by->role, [Role::Director, Role::Manager], true)) {
            throw new ActionRefused('Заводить заявки могут руководитель и менеджеры.');
        }
        $phone = $this->phone($data['phone'] ?? '');
        $name = trim((string) ($data['name'] ?? '')) ?: 'Без имени';
        // Ответственного выбирает руководитель (менеджер ставит себя): проверяем выбор, даже если у клиента он уже есть.
        if ($by->role === Role::Director && filled($data['manager_id'] ?? null)) {
            SalesAccess::assertAssignable(User::find($data['manager_id']));
        }
        $unit = isset($data['unit_id']) ? Unit::find($data['unit_id']) : null;
        $click = isset($data['wa_click_id']) ? WaClick::find($data['wa_click_id']) : null;

        return DB::transaction(function () use ($data, $by, $source, $phone, $name, $unit, $click) {
            $client = $this->clients->findOrCreateLocked($phone, $name, $source);
            if ($client->manager_id === null) {
                $managerId = $by->role === Role::Manager ? $by->id : ($data['manager_id'] ?? null);
                if (filled($managerId)) {
                    $client->update(['manager_id' => $managerId]);
                }
            }

            $fromClick = $click ? ['page' => $click->page] + $click->only(self::UTM) : [];

            return Lead::create([
                'client_id' => $client->id,
                'type' => $data['type'] ?? LeadType::Callback,
                'status' => LeadStatus::InProgress,
                'source' => $source,
                'name' => $name,
                'phone' => $phone,
                'comment' => $data['comment'] ?? null,
                'unit_id' => $unit?->id,
                'unit_code' => $unit?->code ?? $click?->unit_code,
                'layout' => $unit?->layout_id ?? $click?->layout,
                'wa_click_id' => $click?->id,
                'created_by' => $by->id,
            ] + array_filter($fromClick, fn ($v) => $v !== null));
        });
    }

    private function phone(string $raw): string
    {
        return Phone::normalize($raw) ?? throw new ActionRefused(Phone::HINT);
    }

    private function unit(array $data): ?Unit
    {
        $code = $data['unit_code'] ?? null;

        return $code === null ? null : Unit::where('code', $code)->first();
    }
}

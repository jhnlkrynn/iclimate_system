<?php

namespace App\Services\Advisories;

use App\Models\Notification;
use App\Models\PlantingAdvisory;
use App\Models\User;
use App\Services\Analytics\FarmerDashboardService;
use App\Support\LianBarangays;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * When the MAO publishes an advisory, the farmers it is for get one short alert ("New advisory for your barangay")
 * that links to the Advisories page. The alert carries no advice of its own: the advisory is read in one place.
 * Advisories the system publishes by itself (PAGASA checks, forecast rules) never notify, so farmers are not flooded.
 */
class AdvisoryPublishedNotifier
{
    /**
     * @param  ?string  $category  Manuscript – Naicel (2026-10-08): 'weather' for a hazard alert (typhoon, flood, drought,
     *                             heat), so the farmer dashboard shows it as a weather alert
     * @return int how many farmers were alerted
     */
    public function notify(PlantingAdvisory $advisory, ?string $category = null): int
    {
        // Manuscript – Naicel (2026-10-08): IT can switch these alerts off (System Settings > Notifications).
        if (! \App\Support\SystemSettings::get('notify_farmers_on_publish', true)) {
            return 0;
        }
        $target = LianBarangays::canonicalName($advisory->target_barangay);

        // A farmer with farms in several barangays hears about an advisory for any of them (each farmer once).
        $withFarms = \App\Support\ActiveFarm::available();
        $farmers = User::query()
            ->with('farmerProfile:id,user_id,barangay')
            ->when($withFarms, fn ($q) => $q->with(['farms' => fn ($f) => $f->active()->select('id', 'user_id', 'barangay')]))
            ->where('role', User::ROLE_FARMER)
            ->whereIn('status', [User::STATUS_ACTIVE, User::STATUS_APPROVED])
            ->get()
            ->filter(fn (User $farmer): bool => $target === null
                || ($withFarms && $farmer->farms->contains(fn ($farm) => LianBarangays::canonicalName($farm->barangay) === $target))
                || LianBarangays::canonicalName($farmer->registeredBarangay()) === $target)
            ->values();

        if ($farmers->isEmpty()) {
            return 0;
        }

        $now = now();
        // Manuscript – Naicel (2026-10-08): each alert names its advisory, so the MAO sees how many farmers read it.
        $tracked = \App\Support\SchemaCache::hasColumn('notifications', 'planting_advisory_id');
        DB::transaction(function () use ($farmers, $target, $now, $tracked, $advisory, $category): void {
            foreach ($farmers as $farmer) {
                $locale = $farmer->preferred_language === 'fil' ? 'fil' : 'en';
                Notification::query()->create([
                    'user_id' => $farmer->id,
                    'title' => trans($target ? 'farmer.advisories_page.alert_title' : 'farmer.advisories_page.alert_title_lian', [], $locale),
                    'message' => trans('farmer.advisories_page.alert_message', [], $locale),
                    'type' => 'Advisory',
                    'is_read' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ] + ($tracked ? ['planting_advisory_id' => $advisory->getKey()] : []) + ($category ? ['category' => $category] : []));
            }
        });

        foreach ($farmers as $farmer) {
            Cache::forget('sidebar:unread-notifications:'.$farmer->id);
            FarmerDashboardService::forgetCached($farmer);
        }

        return $farmers->count();
    }
}

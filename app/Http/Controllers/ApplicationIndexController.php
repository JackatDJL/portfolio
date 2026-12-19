<?php

namespace App\Http\Controllers;

use App\Support\ApplicationData;
use Illuminate\Support\Carbon;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\Entry;
use Statamic\Facades\User;

final class ApplicationIndexController extends Controller
{
    public function index()
    {
        $this->authorizeApplications();

        return view('cp.applications.index', [
            'dataUrl' => route('statamic.cp.applications.overview.data'),
            'createUrl' => route('statamic.cp.collections.entries.create', [
                'collection' => 'applications',
                'site' => 'jacks-portfolio',
            ]),
        ]);
    }

    public function data()
    {
        $this->authorizeApplications();

        $applications = Entries::query()
            ->where('collection', 'applications')
            ->whereStatus('any')
            ->get()
            ->map(function ($entry): array {
                $recipient = ApplicationData::group($entry, 'recipient');
                $tracking = ApplicationData::group($entry, 'tracking');
                $cv = ApplicationData::group($entry, 'cv');

                $profileId = $cv['profile'] ?? null;
                if (is_array($profileId)) {
                    $profileId = reset($profileId);
                }
                $profile = is_string($profileId) && $profileId !== '' ? Entry::find($profileId) : null;
                if ($profile && $profile->collectionHandle() !== 'cv_profiles') {
                    $profile = null;
                }
                $lastCorrespondence = collect($tracking['correspondence'] ?? [])
                    ->filter(fn ($item) => is_array($item) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($item['date'] ?? '')))
                    ->sortByDesc(fn ($item) => [$item['date'], ($item['direction'] ?? '') === 'incoming' ? 1 : 0])
                    ->first();

                $status = (string) $entry->value('application_status', 'draft');
                $sentDate = $tracking['sent_date'] ?? null;
                $timerDate = null;

                if ($status === 'sent') {
                    $timerCorrespondence = collect($tracking['correspondence'] ?? [])
                        ->filter(fn ($item) => is_array($item)
                            && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($item['date'] ?? ''))
                            && in_array($item['direction'] ?? null, ['incoming', 'outgoing'], true)
                            && (! $sentDate || $item['date'] >= $sentDate))
                        ->sortByDesc(fn ($item) => [$item['date'], ($item['direction'] ?? '') === 'incoming' ? 1 : 0])
                        ->first();
                    if ($timerCorrespondence) {
                        if ($timerCorrespondence['direction'] === 'outgoing') {
                            $timerDate = $timerCorrespondence['date'];
                        }
                    } else {
                        $timerDate = $sentDate ?: ApplicationData::date($entry);
                    }
                }

                $overdue = false;
                $waitingDays = null;
                if ($timerDate) {
                    try {
                        $sentAt = Carbon::parse($timerDate)->startOfDay();
                        $overdue = $status === 'sent' && now()->startOfDay()->greaterThanOrEqualTo($sentAt->copy()->addDays(14));
                        $waitingDays = max(0, (int) $sentAt->diffInDays(now()->startOfDay()));
                    } catch (\Throwable) {
                        $timerDate = null;
                        $overdue = false;
                        $waitingDays = null;
                    }
                }

                return [
                    'id' => (string) $entry->id(),
                    'reference' => (string) $entry->value('title', ''),
                    'edit_url' => $entry->editUrl(),
                    'organisation' => (string) ($recipient['organisation'] ?? ''),
                    'position' => (string) ($recipient['position'] ?? ''),
                    'last_correspondence' => $lastCorrespondence ? [
                        'date' => (string) $lastCorrespondence['date'],
                        'direction' => (string) ($lastCorrespondence['direction'] ?? ''),
                    ] : null,
                    'cv' => $profile
                        ? (string) $profile->value('title', 'CV-Profil')
                        : ($profileId ? 'Profil nicht verfügbar' : 'Standard-CV'),
                    'status' => $status,
                    'overdue' => $overdue,
                    'waiting_days' => $waitingDays,
                ];
            })
            ->values();

        return response()->json(['applications' => $applications])
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    private function authorizeApplications(): void
    {
        abort_unless(User::current()?->isSuper(), 403);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Mail\Support;

use App\Modules\Auth\Models\User;
use App\Modules\Leads\Models\Lead;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\ClientFile;
use App\Modules\Sales\Support\ClientCare;

/**
 * The files kept in LiquifyCRM that can go with an email (Gmail phase 3): the client's storage (invoices,
 * proposals, contracts) as far as this person may open each file (`ClientPolicy::viewFile`), or for a lead with
 * no client yet the files added on the lead. Newest first, at most 30.
 */
final class EmailFiles
{
    /** @return list<ClientFile> */
    public static function for(Lead|Client $about, User $user): array
    {
        if (! ClientCare::ready()) {
            return [];
        }

        $client = $about instanceof Client ? $about : ($about->getAttribute('client_id') !== null ? Client::query()->find($about->getAttribute('client_id')) : null);

        if ($client !== null) {
            return ClientFile::query()->ofClient($client)->latest('id')->limit(30)->get()
                ->filter(fn (ClientFile $file): bool => $user->can('viewFile', [$client, $file]))
                ->values()
                ->all();
        }

        if (! $user->can('update', $about)) {
            return [];
        }

        return ClientFile::query()
            ->where('fileable_type', $about->getMorphClass())
            ->where('fileable_id', $about->getKey())
            ->latest('id')
            ->limit(30)
            ->get()
            ->all();
    }
}

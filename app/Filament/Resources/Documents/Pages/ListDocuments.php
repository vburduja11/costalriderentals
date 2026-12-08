<?php

namespace App\Filament\Resources\Documents\Pages;

use App\Filament\Resources\Documents\DocumentResource;
use Filament\Resources\Pages\ListRecords;
use App\Models\Document;
use Illuminate\Database\Eloquent\Builder;

class ListDocuments extends ListRecords
{
    protected static string $resource = DocumentResource::class;

    protected ?string $subheading = 'Every PDF across all bookings. Files are private; links open for 10 minutes.';

    /**
     * Search by booking number (with or without #), document number or renter name.
     *
     * @param  Builder<Document>  $query
     * @return Builder<Document>
     */
    protected function applySearchToTableQuery(Builder $query): Builder
    {
        $search = trim((string) $this->getTableSearch());
        if ($search === '') {
            return $query;
        }
        $term = '%'.ltrim($search, '#').'%';

        return $query->where(fn (Builder $q) => $q->where('number', 'like', $term)
            ->orWhereHas('reservation', fn (Builder $r) => $r->where('number', 'like', $term)
                ->orWhereHas('customer', fn (Builder $c) => $c->where('first_name', 'like', $term)->orWhere('last_name', 'like', $term)->orWhere('email', 'like', $term))));
    }
}

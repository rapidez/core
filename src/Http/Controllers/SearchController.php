<?php

namespace Rapidez\Core\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Rapidez\Core\Models\Scopes\IsActiveScope;
use Rapidez\Core\Models\SearchQuery;
use TorMorten\Eventy\Facades\Eventy;

class SearchController
{
    public function __invoke(Request $request)
    {
        if (! $request->q) {
            return view('rapidez::search.overview');
        }

        try {
            $searchQuery = $this->track($request);
        } catch (ValidationException $e) {
            $searchQuery = null;
        }

        if ($searchQuery && $searchQuery->is_active === 1 && $searchQuery->redirect) {
            return redirect($searchQuery->redirect, 301);
        }

        return view('rapidez::search.overview');
    }

    public function store(Request $request)
    {
        if (! $request->q) {
            return response()->json(['success' => true]);
        }

        $this->track($request);

        return response()->json(['success' => true]);
    }

    public function proxy(Request $request): JsonResponse
    {
        $customer = auth('magento-customer')->user();

        abort_unless(config($customer ? 'rapidez.system.proxy_customer_search' : 'rapidez.system.proxy_guest_search'), 404);

        $response = Http::withBody($request->getContent())->post(config('rapidez.es_url') . '/_msearch');
        $data = $response->object();

        collect($data->responses ?? [])
            ->flatMap(fn (object $result) => $result->hits->hits ?? [])
            ->filter(fn (object $hit) => isset($hit->_source))
            ->each(function (object $hit) use ($customer) {
                $hit->_source->encrypted = (object) collect($hit->_source->encrypted ?? [])
                    ->map(fn (string $value) => rescue(fn () => json_decode(Crypt::decryptString($value))))
                    ->all();

                $hit->_source = Eventy::filter('search.result', $hit->_source, $customer);
                unset($hit->_source->encrypted);
            });

        return response()->json($data, $response->status());
    }

    public function track(Request $request): SearchQuery
    {
        $request->validate(['q' => 'required|string|max:255']);

        // Prevent automatic indexing each time it is updated.
        config('rapidez.models.search_query')::disableSearchSyncing();
        $searchQuery = config('rapidez.models.search_query')::withoutGlobalScope(IsActiveScope::class)
            ->firstOrCreate(
                [
                    'query_text' => Str::lower($request->q),
                    'store_id'   => config('rapidez.store'),
                ],
                [
                    'num_results' => $request->results ?? 0,
                    'popularity'  => 0,
                ]
            );

        $searchQuery->popularity++;
        if ($request->has('results')) {
            $searchQuery->num_results = $request->results;
        }
        $searchQuery->save();

        return $searchQuery;
    }
}

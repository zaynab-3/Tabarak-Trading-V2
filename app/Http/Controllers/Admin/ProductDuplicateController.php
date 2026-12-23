<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Products\ProductDuplicateReview;
use App\Services\Products\ProductPresenter;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProductDuplicateController extends Controller
{
    public function index(Request $request, ProductDuplicateReview $review, ProductPresenter $presenter): Response
    {
        Gate::authorize('viewAny', Product::class);
        $data = $request->validate(['page' => ['nullable', 'integer', 'min:1']]);
        $page = (int) ($data['page'] ?? 1);
        $pairs = $review->candidates();
        $slice = $pairs->forPage($page, 20)->values();
        $ids = $slice->flatMap(fn ($pair) => [$pair['first_id'], $pair['second_id']])->unique()->values();
        $products = Product::query()->whereIn('id', $ids)
            ->with(['brand:id,name,slug', 'category:id,name,slug', 'primaryImage.media'])->get()->keyBy('id');
        $items = $slice->filter(fn ($pair) => $products->has($pair['first_id']) && $products->has($pair['second_id']))
            ->map(fn ($pair) => [
                'reason' => $pair['reason'],
                'first' => $presenter->summary($products->get($pair['first_id'])),
                'second' => $presenter->summary($products->get($pair['second_id'])),
            ])->values();

        return Inertia::render('Admin/Products/Duplicates', [
            'candidates' => new LengthAwarePaginator($items, $pairs->count(), 20, $page, ['path' => $request->url()]),
        ]);
    }
}

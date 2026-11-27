<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Tag;
use Illuminate\Http\Request;

class MetaApiController extends Controller
{
    public function categories()
    {
        return response()->json([
            'data' => Category::where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'slug', 'icon']),
        ]);
    }

    public function tags(Request $request)
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:32']]);
        $query = Tag::query()->whereHas('posts', fn ($posts) => $posts->visible())->orderByDesc('post_count')->orderBy('name');

        if (isset($filters['q'])) {
            $pattern = '%'.strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])->limit(10);
        } elseif ($request->boolean('hot')) {
            $query->limit(10);
        }

        return response()->json(['data' => $query->get(['id', 'name', 'slug', 'post_count'])]);
    }

    public function banners()
    {
        return response()->json([
            'data' => Banner::active()->get(['id', 'title', 'content', 'link', 'image_path', 'type']),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AchievementResource;
use App\Models\Achievement;
use App\Settings\SiteSettings;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class AchievementController extends Controller implements HasMiddleware
{
    public static function middleware()
    {
        return [
            new Middleware('auth:sanctum', only: ['index']),
        ];
    }

    public function index()
    {
        if (!app(SiteSettings::class)->achievements_enabled) {
            return AchievementResource::collection([]);
        }

        $achievements = Achievement::query()
            ->shown()
            ->with('levels', 'game')
            ->get();

        return AchievementResource::collection($achievements);
    }
}

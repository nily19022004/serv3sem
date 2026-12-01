<?php

namespace App\Http\Middleware;

use App\Models\ArticleView;
use Closure;
use Illuminate\Http\Request;

class LogArticleView
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->isMethod('GET') && $request->routeIs('article.show')) {
            $url = $request->path();
            $userId = $request->user()?->id;

            // Не считаем повтор, если этот пользователь уже смотрел эту статью за последние 30 минут
            $alreadyViewed = ArticleView::where('url', $url)
                ->where('user_id', $userId)
                ->where('created_at', '>=', now()->subMinutes(30))
                ->exists();

            if (!$alreadyViewed) {
                ArticleView::create([
                    'url' => $url,
                    'user_id' => $userId,
                ]);
            }
        }

        return $next($request);
    }
}
<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Jobs\VeryLongJob;
use App\Models\Article;
use App\Models\User;
use App\Notifications\NewArticleNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

class ArticleController extends Controller
{
    public function index()
    {
        $this->authorize('viewAny', Article::class);

        $page = request('page', 1);

        $articlesData = Cache::remember('articles_page_' . $page, 3600, function () {
            return Article::latest()->paginate(5)->toArray();
        });

        return response()->json($articlesData);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Article::class);

        $request->validate([
            'datePublic' => 'required',
            'title' => 'required',
            'desc' => 'required',
        ]);

        $article = new Article;
        $article->datePublic = $request->datePublic;
        $article->title = $request->title;
        $article->desc = $request->desc;
        $article->save();

        VeryLongJob::dispatch($article);

        $readers = User::where('role_id', 2)->get()
            ->reject(fn ($user) => Auth::id() === $user->id);

        Notification::send($readers, new NewArticleNotification($article));

        for ($i = 1; $i <= 10; $i++) {
            Cache::forget('articles_page_' . $i);
        }

        return response()->json($article, 201);
    }

    public function show(Article $article)
    {
        $this->authorize('view', $article);

        $cachedData = Cache::rememberForever('article_' . $article->id, function () use ($article) {
            $article->load([
                'comments' => fn ($query) => $query->where('is_approved', true)->latest(),
            ]);

            return [
                'article' => $article->toArray(),
                'comments' => $article->comments->toArray(),
            ];
        });

        return response()->json($cachedData);
    }

    public function update(Request $request, Article $article)
    {
        $this->authorize('update', $article);

        $request->validate([
            'datePublic' => 'required',
            'title' => 'required',
            'desc' => 'required',
        ]);

        $article->datePublic = $request->datePublic;
        $article->title = $request->title;
        $article->desc = $request->desc;
        $article->save();

        Cache::flush();

        return response()->json($article);
    }

    public function destroy(Article $article)
    {
        $this->authorize('delete', $article);
        $article->delete();

        Cache::flush();

        return response()->json(['message' => 'Статья удалена']);
    }

    public function readNotification($notificationId)
    {
        $notification = Auth::user()->notifications()->findOrFail($notificationId);
        $notification->markAsRead();

        return response()->json([
            'message' => 'Уведомление прочитано',
            'article_id' => $notification->data['article_id'],
        ]);
    }
}
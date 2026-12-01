<?php

namespace App\Http\Controllers;

use App\Models\Article;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use App\Mail\ArticleMail;
use App\Jobs\VeryLongJob;
use App\Models\User;
use App\Notifications\NewArticleNotification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Cache;

class ArticleController extends Controller
{
    public function index()
    {
        $this->authorize('viewAny', Article::class);

        $page = request('page', 1);
        $perPage = 5;

        // Кэшируем ТОЛЬКО массивы (без объектов и пагинаторов)
        $articlesData = Cache::remember('articles_page_' . $page, 3600, function () use ($perPage) {
            // Берем статьи и превращаем в массив
            return Article::latest()->paginate($perPage)->toArray();
        });

        // Восстанавливаем модели из массива
        $articlesCollection = Article::hydrate($articlesData['data']);

        // Собираем пагинатор заново из полученных данных
        $articles = new \Illuminate\Pagination\LengthAwarePaginator(
            $articlesCollection,
            $articlesData['total'],
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );

        return view('articles.index', ['articles' => $articles]);
    }

    public function create()
    {
        $this->authorize('create', Article::class);
        return view('articles/create');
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
        $result = $article->save();

        if ($result) {
            VeryLongJob::dispatch($article);

            // --- НОВЫЙ КОД ---
            // Ищем всех читателей (role_id = 2)
            $readers = User::where('role_id', 2)->get();

            // Исключаем текущего пользователя (если он вдруг читатель, но сейчас на сайте)
            $readers = $readers->reject(function ($user) {
                return Auth::check() && Auth::id() === $user->id;
            });

            // Отправляем уведомление
            Notification::send($readers, new NewArticleNotification($article));
            // -----------------
        }

        for ($i = 1; $i <= 10; $i++) {
            Cache::forget('articles_page_' . $i);
        }

        return redirect(route('article.index'));
    }

    public function show(Article $article)
    {
        $this->authorize('view', $article);

        // Кэшируем данные навсегда (массивы, а не объекты)
        $cachedData = Cache::rememberForever('article_' . $article->id, function () use ($article) {
            // Загружаем статью с одобренными комментариями
            $article->load([
                'comments' => function ($query) {
                    $query->where('is_approved', true)->latest();
                }
            ]);

            // Возвращаем статью вместе с комментариями в виде массива
            return [
                'article' => $article->toArray(),
                'comments' => $article->comments->toArray(),
            ];
        });

        // Восстанавливаем модель статьи из массива
        $cachedArticle = new Article();
        $cachedArticle->id = $cachedData['article']['id'];
        $cachedArticle->datePublic = $cachedData['article']['datePublic'];
        $cachedArticle->title = $cachedData['article']['title'];
        $cachedArticle->desc = $cachedData['article']['desc'];
        $cachedArticle->created_at = $cachedData['article']['created_at'];
        $cachedArticle->updated_at = $cachedData['article']['updated_at'];

        // Восстанавливаем комментарии
        $commentsCollection = collect();
        foreach ($cachedData['comments'] as $commentData) {
            $commentsCollection->push(new \App\Models\Comment($commentData));
        }

        // Привязываем восстановленные комментарии к статье
        $cachedArticle->setRelation('comments', $commentsCollection);

        return view('articles/show', ['article' => $cachedArticle]);
    }

    public function edit(Article $article)
    {
        $this->authorize('update', $article);
        return view('articles/edit', ['article' => $article]);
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

        Cache::flush(); // <--- ОЧИЩАЕМ ВЕСЬ КЭШ

        return redirect(route('article.show', ['article' => $article->id]));
    }

    public function destroy(Article $article)
    {
        $this->authorize('delete', $article);
        $article->delete();

        Cache::flush(); // <--- ОЧИЩАЕМ ВЕСЬ КЭШ

        return redirect()->route('article.index');
    }

    public function readNotification($notificationId)
    {
        // Находим уведомление текущего пользователя по ID
        $notification = Auth::user()->notifications()->findOrFail($notificationId);

        // Отмечаем как прочитанное
        $notification->markAsRead();

        // Достаем ID статьи из данных уведомления
        $articleId = $notification->data['article_id'];

        // Редиректим на просмотр этой статьи
        return redirect()->route('article.show', $articleId);
    }
}
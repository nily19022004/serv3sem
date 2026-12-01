<?php

namespace App\Console\Commands;

use App\Mail\DailyStatsMail;
use App\Models\ArticleView;
use App\Models\Comment;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendDailyStats extends Command
{
    protected $signature = 'stats:send-daily';
    protected $description = 'Отправляет модераторам статистику за день: просмотры статей и новые комментарии';

    public function handle(): int
    {
        $today = today();

        // Просмотры по каждому url за сегодня
        $viewsByUrl = ArticleView::whereDate('created_at', $today)
            ->select('url', DB::raw('COUNT(*) as views'))
            ->groupBy('url')
            ->orderByDesc('views')
            ->get();

        $totalViews = (int) $viewsByUrl->sum('views');

        // Комментарии, добавленные сегодня
        $commentsCount = Comment::whereDate('created_at', $today)->count();

        $moderators = User::where('role_id', 1)->get();

        if ($moderators->isEmpty()) {
            $this->warn('Модераторы не найдены.');
            return self::SUCCESS;
        }

        foreach ($moderators as $moderator) {
            Mail::to($moderator->email)
                ->send(new DailyStatsMail($totalViews, $viewsByUrl, $commentsCount));
        }

        $this->info("Отправлено модераторам: {$moderators->count()}");
        return self::SUCCESS;
    }
}
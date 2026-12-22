<?php

namespace App\Policies;

use App\Enums\KbArticleStatus;
use App\Models\KbArticle;
use App\Models\User;

class KbArticlePolicy
{
    public function view(User $user, KbArticle $article): bool
    {
        return $user->isStaff() || $article->status === KbArticleStatus::Published;
    }

    public function create(User $user): bool
    {
        return $user->isStaff();
    }

    public function update(User $user, KbArticle $article): bool
    {
        return $user->isStaff();
    }

    public function delete(User $user, KbArticle $article): bool
    {
        return $user->isAdmin();
    }
}

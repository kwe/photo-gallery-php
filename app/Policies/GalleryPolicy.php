<?php

namespace App\Policies;

use App\Models\Gallery;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class GalleryPolicy
{
    public function view(User $user, Gallery $gallery): Response
    {
        return $this->ownerOnly($user, $gallery);
    }

    public function update(User $user, Gallery $gallery): Response
    {
        return $this->ownerOnly($user, $gallery);
    }

    public function delete(User $user, Gallery $gallery): Response
    {
        return $this->ownerOnly($user, $gallery);
    }

    private function ownerOnly(User $user, Gallery $gallery): Response
    {
        return $user->id === $gallery->user_id ? Response::allow() : Response::denyAsNotFound();
    }
}

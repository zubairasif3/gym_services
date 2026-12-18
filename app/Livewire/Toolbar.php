<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\Attributes\On;

class Toolbar extends Component
{
    public $notificationsCount = 0;
    public $messagesCount = 0;
    public $followingCount = 0;
    public $showNotifications = false;
    public $showMessages = false;
    public $showProfile = false;
    
    public function mount()
    {
        $this->loadCounts();
    }
    
    #[On('notification-created')]
    #[On('notification-read')]
    #[On('message-received')]
    #[On('message-read')]
    #[On('follower-added')]
    #[On('follower-removed')]
    public function loadCounts()
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        try {
            $this->notificationsCount = $user->unreadNotifications()
                ->where('type', '!=', 'new_message')
                ->count();
        } catch (\Throwable $e) {
            $this->notificationsCount = 0;
        }

        try {
            $this->messagesCount = $this->getUnreadMessagesCount();
        } catch (\Throwable $e) {
            $this->messagesCount = 0;
        }

        try {
            $this->followingCount = \App\Models\User::followingCount($user->id);
        } catch (\Throwable $e) {
            $this->followingCount = 0;
        }
    }
    
    private function getUnreadMessagesCount()
    {
        $userId = auth()->id();
        if (! $userId) {
            return 0;
        }

        return (int) \App\Models\ChatRoom::query()
            ->where(function ($query) use ($userId) {
                $query->where('sender_id', $userId)
                    ->orWhere('receiver_id', $userId);
            })
            ->whereHas('messages', function ($query) use ($userId) {
                $query->where('sender_id', '!=', $userId)
                    ->whereRaw(
                        '(SELECT last_read_at FROM chat_room_participants WHERE chat_room_participants.chat_room_id = chat_messages.chat_room_id AND chat_room_participants.user_id = ? LIMIT 1) IS NULL
                         OR chat_messages.created_at > (SELECT last_read_at FROM chat_room_participants WHERE chat_room_participants.chat_room_id = chat_messages.chat_room_id AND chat_room_participants.user_id = ? LIMIT 1)',
                        [$userId, $userId]
                    );
            })
            ->count();
    }
    
    public function toggleNotifications()
    {
        $this->showNotifications = !$this->showNotifications;
        $this->showMessages = false;
        $this->showProfile = false;
    }
    
    public function toggleMessages()
    {
        $this->showMessages = !$this->showMessages;
        $this->showNotifications = false;
        $this->showProfile = false;
    }
    
    public function toggleProfile()
    {
        $this->showProfile = !$this->showProfile;
        $this->showNotifications = false;
        $this->showMessages = false;
    }
    
    public function openChat()
    {
        $this->dispatch('open-chat-sidebar');
    }
    
    public function render()
    {
        return view('livewire.toolbar');
    }
}

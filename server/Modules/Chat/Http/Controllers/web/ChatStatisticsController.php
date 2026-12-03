<?php

namespace Modules\Chat\Http\Controllers\web;

use App\Admin\Controllers\MainController;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;

class ChatStatisticsController extends MainController
{
    public $permission_name = 'chat-statistics';

    public const PERMISSION = 'chat.browse-statistics';

    public function index(Content $content)
    {
        if (! Admin::user()->can('*')) {
            \Encore\Admin\Auth\Permission::check(self::PERMISSION);
        }

        return $content
            ->title(__('Chat Statistics'))
            ->description(__('Messages, conversations and people of the chat'))
            ->view('chat::chat_statistics');
    }
}

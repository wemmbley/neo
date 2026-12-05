<?php

declare(strict_types=1);

namespace Modules\CMS\Http;

use Modules\CMS\Services\Comments;
use Neo\Network\Http\Request;

/**
 * Приём комментария с сайта: POST /cms/comments. Поля: type (post|page), id, parent_id, name, email, body и скрытое
 * поле-ловушка website. Отвечает JSON; о причине отказа сообщает кодом (403 запрещено, 404, 422 ошибки полей, 429 слишком часто).
 */
final class CommentController
{
    public function __construct(private readonly Comments $comments) {}

    public function store(Request $request): mixed
    {
        $result = $this->comments->submit(
            [
                'type' => $request->input('type'),
                'id' => $request->input('id'),
                'parent_id' => $request->input('parent_id'),
                'name' => $request->input('name'),
                'email' => $request->input('email'),
                'body' => $request->input('body'),
                'website' => $request->input('website'),
            ],
            $request->user(),
            (string) $request->ip(),
            $request->header('User-Agent'),
        );

        return response(
            (string) json_encode(
                $result['ok']
                    ? ['ok' => true, 'status' => $result['status'], 'message' => (string) __('cms::cms.comment.thanks_' . $result['status'])]
                    : ['ok' => false, 'errors' => $result['errors']],
                JSON_UNESCAPED_UNICODE,
            ),
            $result['code'],
            ['Content-Type' => 'application/json; charset=utf-8'],
        );
    }
}

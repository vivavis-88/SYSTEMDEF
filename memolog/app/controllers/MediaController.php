<?php

declare(strict_types=1);

/** Serves store / product photos stored in the database. Photo ids are immutable, so they cache for a long time. */
class MediaController extends BaseController
{
    public function index(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $asset = $id > 0 ? ImageStore::fetch($id) : null;
        if ($asset === null) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Image not found.';
            exit;
        }

        // Release the session lock so many thumbnails can load in parallel.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        header_remove('Pragma');
        header_remove('Expires');
        header('Content-Type: ' . $asset['mime']);
        header('Content-Length: ' . strlen($asset['bytes']));
        header('Cache-Control: public, max-age=2592000, immutable');
        header('X-Content-Type-Options: nosniff');
        echo $asset['bytes'];
        exit;
    }
}

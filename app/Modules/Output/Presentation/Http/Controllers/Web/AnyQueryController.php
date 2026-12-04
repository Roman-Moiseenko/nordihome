<?php

namespace App\Modules\Output\Presentation\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Output\Application\Queries\Feed\AnyQueryFeedQuery;

class AnyQueryController extends Controller
{

    public function __construct(
        private readonly AnyQueryFeedQuery $anyQueryFeedQuery,
    )
    {

    }

    public function index()
    {
        $data = $this->anyQueryFeedQuery->execute();
        $date = now()->format('Y-m-d\TH:i');

        $content = view('output.feed-yandex', compact('data', 'date'))->render();
        ob_end_clean();

        return response($content)->header('Content-Type', 'text/xml');

    }


}

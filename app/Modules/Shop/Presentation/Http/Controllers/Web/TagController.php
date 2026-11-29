<?php
declare(strict_types=1);

namespace App\Modules\Shop\Presentation\Http\Controllers\Web;

use App\Modules\Shop\Application\Queries\Tag\TagPageQuery;
use Illuminate\Http\Request;

class TagController extends ShopAbstractController
{
    public function __construct(
        private readonly TagPageQuery $tagPageQuery,
    )
    {
    }

    public function view(Request $request, string $slug)
    {
        $data = $this->tagPageQuery->execute(
            $slug,
            $request->all(),
            $this->getClient($request)
        );
        if (is_null($data)) {
            abort(404, 'Метка (тег) не найдена');
        }
        return view('shop.product.index', [
            'pageData' => $data,
            'request' => $request->all(),
        ]);
    }
}

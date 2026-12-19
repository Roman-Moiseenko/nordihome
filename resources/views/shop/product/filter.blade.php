@php
    use App\Modules\Shop\Application\DTOs\Elements\UrlData;use App\Modules\Shop\Application\DTOs\Entities\CategoryRoomMainData;use App\Modules\Shop\Application\DTOs\Entities\CategoryRoomSecondData;use App\Modules\Shop\Application\DTOs\PageElements\FilterProductsData;
    /** @var FilterProductsData  $filters*/
    /** @var CategoryRoomSecondData $secondInfo */
    /** @var CategoryRoomMainData $mainInfo */
    /** @var UrlData $back */

@endphp
<div class="filters">
    <div class="mobile-close"><i class="fa-light fa-xmark"></i></div>
    <div class="base-filter">
        @if(!is_null($mainInfo))
            <div class="children">
                @if(!is_null($mainInfo->back))
                    <a href="{{ $mainInfo->back->url }}" class="heading">{{ $mainInfo->back->name }}</a>
                @endif
                <div>
                    <b>{{ $mainInfo->name }}</b>
                </div>
                @foreach($mainInfo->children as $child)
                    <div class="m-l_10 f-z_16">
                        <a href="{{ $child->url }}">{{ $child->name }}</a>
                    </div>
                @endforeach
            </div>
            <br>
        @endif
        @if(!is_null($secondInfo))
            <div class="children">
                <a href="{{ $secondInfo->back->url}}" class="heading">{{ $secondInfo->back->name }}</a>
                @foreach($secondInfo->children as $child)
                    <div class="f-z_16 m-l_10">
                        <a href="{{ $child->url }}">{{ $child->name }}</a>
                    </div>
                @endforeach
            </div>
        @endif
            <x-widget.numeric name="price" min-value="{{ $filters->price->min }}" max-value="{{ $filters->price->max }}"
                              current-min="{{ $request['price'][0] ?? '' }}"
                              current-max="{{ $request['price'][1] ?? '' }}"
                              class="mt-3">
                Цена
            </x-widget.numeric>

        <x-widget.check name="discount" class="mt-3" checked="{{ isset($request['discount']) }}">Акция</x-widget.check>
    </div>
    <div class="attribute-filter">
        @foreach($filters->attributes as $attribute)
            <div>
                @if($attribute->isBool)
                    <x-widget.check name="a_{{ $attribute->id }}" class="mt-2" value="{{ $attribute->id }}"
                                    checked="{{ isset($request['a_' . $attribute->id]) }}">
                        {{ $attribute->name }}</x-widget.check>
                    <hr/>
                @endif
                @if($attribute->isNumeric)
                        <x-widget.numeric name="a_{{ $attribute->id }}" min-value="{{ $attribute->min }}"
                                          max-value="{{ $attribute->max }}"
                                          current-min="{{ $request['a_' . $attribute->id][0] ?? '' }}"
                                          current-max="{{ $request['a_' . $attribute->id][1] ?? '' }}"
                                          class="mt-3">
                            {{ $attribute->name }}
                        </x-widget.numeric>
                    <hr/>
                @endif
                @if($attribute->isVariant)
                    <x-widget.variant class="" caption="{{ $attribute->name }}" id="{{ $attribute->id }}">
                        @foreach($attribute->variants as $variant)
                            <x-widget.variant-item name="a_{{ $attribute->id }}[]" id="{{ $variant->id }}"
                                                   caption="{{ $variant->name }}"
                                                   image="{{ $variant->image }}"
                                                   checked="{{ isset($request['a_' . $attribute->id]) ? in_array($variant->id, $request['a_' . $attribute->id]) : false }}"
                                                   alt="{{ $variant->name }}"
                            />
                        @endforeach
                    </x-widget.variant>
                    <hr/>
                @endif

            </div>
        @endforeach
    </div>
    <div class="dimensions-filter">
        <x-widget.numeric name="height" min-value="{{ $filters->height->min }}" max-value="{{ $filters->height->max }}"
                          current-min="{{ isset($request['height']) ? $request['height'][0] : '' }}"
                          current-max="{{ isset($request['height']) ? $request['height'][1] : '' }}"
                          class="mt-3">
            Высота
        </x-widget.numeric>
        <x-widget.numeric name="width" min-value="{{ $filters->width->min }}" max-value="{{ $filters->width->max }}"
                          current-min="{{ isset($request['width']) ? $request['width'][0] : '' }}"
                          current-max="{{ isset($request['width']) ? $request['width'][1] : '' }}"
                          class="mt-3">
            Ширина (Диаметр)
        </x-widget.numeric>
        <x-widget.numeric name="depth" min-value="{{ $filters->depth->min }}" max-value="{{ $filters->depth->max }}"
                          current-min="{{ isset($request['depth']) ? $request['depth'][0] : '' }}"
                          current-max="{{ isset($request['depth']) ? $request['depth'][1] : '' }}"
                          class="mt-3">
            Длина (Глубина)
        </x-widget.numeric>
    </div>
    <div class="buttons-filter">
        <button class="btn btn-black w-auto">Применить</button>
        <button id="clear-filter" class="btn btn-black w-auto" type="button">Сбросить</button>
    </div>
    <script>
        (function () {
            const filters = (document.currentScript && document.currentScript.closest('.filters'))
                || document.querySelector('.filters');
            const form = filters ? filters.closest('form') : null;
            if (!form) return;

            form.addEventListener('submit', function () {
                form.querySelectorAll('.price-range').forEach(function (range) {
                    const inputs = range.querySelectorAll('input[type="number"]');

                    const allEmpty = Array.prototype.every.call(inputs, function (input) {
                        return input.value.trim() === '';
                    });

                    // Пустой диапазон не должен попадать в GET-параметры.
                    // Если заполнена хотя бы одна граница — оставляем оба поля,
                    // чтобы сохранить позиции price[]/a_*[] на бэкенде.
                    if (allEmpty) {
                        inputs.forEach(function (input) {
                            input.disabled = true;
                        });
                    }
                });
            });
        })();
    </script>
</div>

<x-filament-panels::page>
    @vite('resources/css/chessboard.css')

    <div class="cb" wire:poll.30s.visible>
        @if ($this->lead)
            <p class="cb-note">Заявка: {{ $this->lead->name }}, {{ $this->lead->phone }}. Выберите помещение, клиент подставится в бронь сам.</p>
        @endif

        <div class="cb-bar">
            <label>Блок
                <select wire:model.live="blockId">
                    @foreach ($this->blocks as $block)
                        <option value="{{ $block->id }}">{{ $block->project->name }} · {{ $block->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Тип
                <select wire:model.live="type">
                    <option value="">Все</option>
                    @foreach ($types as $item)
                        <option value="{{ $item->value }}">{{ $item->getLabel() }}</option>
                    @endforeach
                </select>
            </label>
            <label>Комнат
                <select wire:model.live="rooms">
                    <option value="">Все</option>
                    @foreach (['1' => '1', '2' => '2', '3' => '3', '4' => '4+'] as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Статус
                <select wire:model.live="status">
                    <option value="">Все</option>
                    @foreach ($totals as $total)
                        <option value="{{ $total['status']->value }}">{{ $total['status']->getLabel() }}</option>
                    @endforeach
                </select>
            </label>
            <div class="cb-totals">
                @foreach ($totals as $total)
                    <span class="cb-dot" data-status="{{ $total['status']->value }}">{{ $total['status']->getLabel() }}: {{ $total['count'] }}</span>
                @endforeach
            </div>
        </div>

        <div class="cb-board">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Этаж</th>
                        @foreach ($entrances as $entrance)
                            <th scope="col">{{ $entrance ? 'Подъезд '.$entrance : 'Без подъезда' }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($floors as $number => $units)
                        <tr wire:key="floor-{{ $blockId }}-{{ $number }}">
                            <th scope="row">{{ $number }}</th>
                            @foreach ($units->every(fn ($unit) => $unit->entrance === null) ? [null] : $entrances as $entrance)
                                <td @if ($units->every(fn ($unit) => $unit->entrance === null)) colspan="{{ max(1, count($entrances)) }}" @endif>
                                    <div class="cb-row">
                                        @foreach ($units->where('entrance', $entrance) as $unit)
                                            <button type="button" class="cb-cell" wire:key="unit-{{ $unit->id }}" wire:click="choose({{ $unit->id }})"
                                                data-status="{{ $unit->status->value }}" data-match="{{ $this->matches($unit) ? 'true' : 'false' }}"
                                                data-basket="{{ in_array($unit->id, $basket, true) ? 'true' : 'false' }}"
                                                aria-pressed="{{ $unit->id === $unitId ? 'true' : 'false' }}"
                                                aria-label="{{ $unit->title() }}, {{ str_replace('.', ',', $unit->area) }} м², {{ $unit->status->getLabel() }}">
                                                <b>{{ $unit->number }} <span>{{ $unit->rooms ? $unit->rooms.'к' : '' }}</span></b>
                                                {{ str_replace('.', ',', $unit->area) }} м²<br>
                                                {{ $unit->price === null ? 'нет цены' : $unit->currency->short($unit->price) }}
                                            </button>
                                        @endforeach
                                    </div>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <aside class="cb-side" aria-live="polite">
            @if ($basket)
                <section>
                    <h3>В одну бронь</h3>
                    <ul>
                        @foreach ($this->basketUnits as $unit)
                            <li>{{ $unit->block->name }} · {{ $unit->title() }}
                                <button type="button" class="cb-link" wire:click="toggleBasket({{ $unit->id }})">убрать</button></li>
                        @endforeach
                    </ul>
                    {{ $this->reserveAction }}
                </section>
            @endif

            @if ($unit = $this->selected)
                <section>
                    <span class="cb-dot" data-status="{{ $unit->status->value }}">{{ $unit->status->getLabel() }}</span>
                    <h2>{{ $unit->title() }}</h2>
                </section>
                <dl>
                    <div><dt>Площадь</dt><dd>{{ str_replace('.', ',', $unit->area) }} м²</dd></div>
                    @if ($unit->rooms)<div><dt>Комнат</dt><dd>{{ $unit->rooms }}</dd></div>@endif
                    <div><dt>Этаж</dt><dd>{{ $unit->floor->number }}{{ $unit->entrance ? ', подъезд '.$unit->entrance : '' }}</dd></div>
                    <div><dt>Цена</dt><dd><b>{{ $unit->formattedPrice() ?? 'не указана' }}</b></dd></div>
                    @if ($unit->price !== null)
                        <div><dt>За м²</dt><dd>{{ $unit->currency->format((int) round($unit->price / $unit->area / 100) * 100) }}</dd></div>
                    @endif
                </dl>

                @if ($deal = $unit->activeReservation?->deal)
                    <section>
                        <h3>Сделка № {{ $deal->id }}</h3>
                        @if ($deal->isVisibleTo(auth()->user()))
                            <p>{{ $deal->client->name }}, {{ $deal->client->phone }}</p>
                        @endif
                        <p>Менеджер: {{ $deal->manager->name }}</p>
                        @if ($unit->activeReservation->expires_at)
                            <p>Бронь до {{ $unit->activeReservation->expires_at->format('d.m.Y H:i') }}</p>
                        @endif
                        @if ($deal->isVisibleTo(auth()->user()))
                            <a class="cb-link" href="{{ \App\Filament\Resources\DealResource::getUrl('index', ['tableAction' => 'view', 'tableActionRecord' => $deal->id]) }}">Открыть в сделках</a>
                        @endif
                    </section>
                @endif

                <div class="cb-actions">
                    @if ($unit->status === \App\Enums\UnitStatus::Free && $this->canSell())
                        @if (! $basket)
                            {{ $this->reserveAction }}
                        @endif
                        <x-filament::button color="gray" wire:click="toggleBasket({{ $unit->id }})">
                            {{ in_array($unit->id, $basket, true) ? 'Убрать из списка' : 'Добавить к брони' }}
                        </x-filament::button>
                    @endif
                    @if ($this->withdrawAction->isVisible())
                        {{ $this->withdrawAction }}
                    @endif
                    @if ($this->returnToSaleAction->isVisible())
                        {{ $this->returnToSaleAction }}
                    @endif
                </div>

                @if ($unit->priceChanges->isNotEmpty())
                    <section>
                        <h3>История цены</h3>
                        <ul>
                            @foreach ($unit->priceChanges->take(5) as $change)
                                <li>{{ $change->created_at->format('d.m.Y') }}: {{ $change->old_price === null ? 'без цены' : $change->old_currency->format($change->old_price) }}
                                    → {{ $change->new_price === null ? 'без цены' : $change->new_currency->format($change->new_price) }}<br>
                                    {{ $change->user?->name ?? 'Система' }}</li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            @elseif (! $basket)
                <p>Нажмите на помещение, чтобы увидеть цену, историю и бронь.</p>
            @endif
        </aside>
    </div>
</x-filament-panels::page>

@component('layouts.app', ['title' => __('document::screens.templates.title')])
    <x-ui.page-header :title="__('document::screens.templates.title')" :subtitle="__('document::screens.templates.subtitle')">
        <x-slot:actions>
            @can('viewAny', \Modules\Document\Models\IssuedDocument::class)
                <x-ui.button :href="route('app.document.issued.index')" variant="secondary" icon="file-text">
                    {{ __('document::screens.issued.title') }}
                </x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert tone="success" class="mb-4">{{ session('status') }}</x-ui.alert>
    @endif

    @if ($types !== [])
        <section class="mb-8">
            <h2 class="mb-3 text-base font-semibold text-ink">{{ __('document::screens.templates.registered_types') }}</h2>
            <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($types as $type)
                    <x-ui.card class="flex flex-col justify-between gap-4">
                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-sm font-semibold text-ink">{{ __($type->labelKey()) }}</h3>
                                <x-ui.badge :tone="$type->issuable() ? 'info' : 'neutral'">
                                    {{ $type->issuable() ? __('document::screens.templates.issuable') : __('document::screens.templates.printable_only') }}
                                </x-ui.badge>
                            </div>
                            <p class="mt-1 text-xs text-ink-muted">{{ __($type->descriptionKey()) }}</p>
                            <dl class="mt-3 grid grid-cols-2 gap-2 text-xs">
                                <div>
                                    <dt class="text-ink-subtle">{{ __('document::screens.templates.paper') }}</dt>
                                    <dd class="font-medium text-ink">{{ $type->paperPreset()->label() }}</dd>
                                </div>
                                <div>
                                    <dt class="text-ink-subtle">{{ __('document::screens.templates.orientation') }}</dt>
                                    <dd class="font-medium text-ink">{{ $type->orientation()->label() }}</dd>
                                </div>
                            </dl>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 border-t border-border pt-3">
                            <x-ui.button
                                :href="route('app.document.templates.preview_type', ['type' => $type->key()])"
                                variant="secondary"
                                size="sm"
                                target="_blank"
                                rel="noopener"
                                icon="eye"
                            >
                                {{ __('document::screens.templates.sample_pdf') }}
                            </x-ui.button>

                            @can('create', \Modules\Document\Models\DocumentTemplate::class)
                                <form method="post" action="{{ route('app.document.templates.store') }}" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    <input type="hidden" name="document_type" value="{{ $type->key() }}">
                                    <input type="hidden" name="name" value="{{ __($type->labelKey()) }}">
                                    <x-ui.button type="submit" :variant="$loop->first ? 'primary' : 'secondary'" size="sm" icon="plus">
                                        {{ __('document::screens.templates.create_template') }}
                                    </x-ui.button>
                                </form>
                            @endcan
                        </div>
                    </x-ui.card>
                @endforeach
            </div>
        </section>
    @endif

    <section>
        <h2 class="mb-3 text-base font-semibold text-ink">{{ __('document::screens.templates.saved_templates') }}</h2>

        @can('create', \Modules\Document\Models\DocumentTemplate::class)
            @if ($types !== [] && $institutions->isNotEmpty())
                <x-ui.card class="mb-4">
                    <form method="post" action="{{ route('app.document.templates.store') }}" class="flex flex-wrap items-end gap-3">
                        @csrf
                        <x-ui.field :label="__('document::screens.templates.document_type')" for="new_document_type" :required="true">
                            <select id="new_document_type" name="document_type" required class="min-h-11 rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                                @foreach ($types as $type)
                                    <option value="{{ $type->key() }}">{{ __($type->labelKey()) }}</option>
                                @endforeach
                            </select>
                        </x-ui.field>

                        <x-ui.field :label="__('document::screens.templates.institution')" for="new_institution_uuid">
                            <select id="new_institution_uuid" name="institution_uuid" class="min-h-11 rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                                <option value="">{{ __('document::screens.templates.organization_default') }}</option>
                                @foreach ($institutions as $institution)
                                    <option value="{{ $institution->uuid }}">{{ app()->getLocale() === 'ur' && $institution->name_ur ? $institution->name_ur : $institution->name }}</option>
                                @endforeach
                            </select>
                        </x-ui.field>

                        <x-ui.field :label="__('document::screens.templates.name')" for="new_template_name" :required="true">
                            <x-ui.input id="new_template_name" name="name" required maxlength="150" />
                        </x-ui.field>

                        <x-ui.button type="submit" variant="secondary" icon="plus">
                            {{ __('document::screens.templates.add_institution_template') }}
                        </x-ui.button>
                    </form>
                </x-ui.card>
            @endif
        @endcan

        @if ($templates->isEmpty())
            <x-ui.empty-state
                :title="__('document::screens.templates.empty_title')"
                :body="__('document::screens.templates.empty_body')"
            />
        @else
            <x-ui.table :caption="__('document::screens.templates.saved_templates')">
                <x-slot:head>
                    <tr>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('document::screens.templates.name') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('document::screens.templates.document_type') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('document::screens.templates.institution') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('document::screens.templates.locale_mode') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('document::screens.templates.paper') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('document::screens.templates.version') }}</th>
                        <th scope="col" class="px-4 py-3 text-end">{{ __('ui.actions') }}</th>
                    </tr>
                </x-slot:head>
                @foreach ($templates as $template)
                    @php
                        $typeObj = $types[$template->document_type] ?? null;
                        $typeLabel = $typeObj ? __($typeObj->labelKey()) : $template->document_type;
                        $instLabel = $template->institution
                            ? (app()->getLocale() === 'ur' && $template->institution->name_ur ? $template->institution->name_ur : $template->institution->name)
                            : __('document::screens.templates.organization_default');
                    @endphp
                    <tr>
                        <td class="font-medium text-ink">
                            {{ $template->name }}
                            @if ($template->is_default)
                                <x-ui.badge tone="success" class="ms-2">{{ __('document::screens.templates.default_badge') }}</x-ui.badge>
                            @endif
                        </td>
                        <td>{{ $typeLabel }}</td>
                        <td>{{ $instLabel }}</td>
                        <td>{{ $template->locale_mode->label() }}</td>
                        <td>{{ $template->paper_size->label() }} · {{ $template->orientation->label() }}</td>
                        <td><bdi dir="ltr">v{{ $template->version }}</bdi></td>
                        <td class="text-end">
                            <div class="inline-flex flex-wrap items-center justify-end gap-2">
                                <x-ui.button
                                    :href="route('app.document.templates.preview', $template)"
                                    variant="ghost"
                                    size="sm"
                                    target="_blank"
                                    rel="noopener"
                                >
                                    {{ __('document::screens.templates.preview') }}
                                </x-ui.button>
                                @can('update', $template)
                                    <x-ui.button :href="route('app.document.templates.edit', $template)" variant="secondary" size="sm">
                                        {{ __('document::screens.templates.edit_settings') }}
                                    </x-ui.button>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
            <div class="mt-4">{{ $templates->links() }}</div>
        @endif
    </section>
@endcomponent

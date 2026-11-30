@php
    $isUrdu = app()->getLocale() === 'ur';
    $switchLocale = $isUrdu ? 'en' : 'ur';
    $switchLabel = $isUrdu ? __('ui.gallery.switch_to_english') : __('ui.gallery.switch_to_urdu');
@endphp

@component('layouts.app', ['title' => __('ui.gallery.title'), 'urduFont' => $urduFont ?? 'nastaliq'])
    @slot('scopeLine')
        <span>Gulberg Branch</span>
        <span aria-hidden="true">·</span>
        <span>2026-27</span>
    @endslot

    @slot('topbarActions')
        <x-ui.button variant="ghost" size="sm" :href="route('dev.ui_gallery', ['locale' => $switchLocale])">
            {{ $switchLabel }}
        </x-ui.button>
    @endslot

    @slot('banner')
        <x-ui.banner tone="all-branches" />
    @endslot

    <div class="space-y-8">
        <x-ui.page-header
            :title="__('ui.gallery.title')"
            :subtitle="__('ui.gallery.subtitle')"
            :breadcrumbs="[
                ['label' => __('ui.nav_groups.home'), 'href' => '#'],
                ['label' => __('ui.gallery.title')],
            ]"
        >
            @slot('actions')
                <x-ui.button variant="secondary" icon="download">Export</x-ui.button>
                <x-ui.button variant="primary" icon="plus">{{ __('ui.confirm') }}</x-ui.button>
            @endslot
        </x-ui.page-header>

        {{-- Buttons --}}
        <x-ui.card :title="__('ui.gallery.buttons_section')">
            <div class="flex flex-wrap items-start gap-3">
                <x-ui.button variant="primary" icon="plus">Primary</x-ui.button>
                <x-ui.button variant="secondary" icon="filter">Secondary</x-ui.button>
                <x-ui.button variant="ghost" icon-end="chevron-right">Ghost</x-ui.button>
                <x-ui.button variant="danger" icon="x-circle">Danger</x-ui.button>
                <x-ui.button variant="link" href="#forms">Link</x-ui.button>
                <x-ui.button variant="primary" :loading="true">{{ __('ui.loading') }}</x-ui.button>
                <x-ui.button variant="secondary" :disabled="true" :reason="__('ui.gallery.sample_locked_reason')">
                    Locked action
                </x-ui.button>
            </div>
            <div class="mt-4 flex flex-wrap items-center gap-3">
                <x-ui.button size="sm" variant="secondary">Small (32px)</x-ui.button>
                <x-ui.button size="md" variant="primary">Medium (40/44px)</x-ui.button>
                <x-ui.button size="lg" variant="secondary">Large (48px)</x-ui.button>
            </div>
        </x-ui.card>

        {{-- Fields & Inputs --}}
        <x-ui.card id="forms" :title="__('ui.gallery.forms_section')">
            <div class="grid max-w-[var(--container-form)] grid-cols-1 gap-4 md:grid-cols-2">
                <x-ui.field
                    :label="__('ui.gallery.sample_cnic_label')"
                    for="gallery_cnic"
                    :help="__('ui.gallery.sample_cnic_help')"
                    :required="true"
                >
                    <x-ui.input id="gallery_cnic" name="cnic" dir="ltr" inputmode="numeric" value="35202-1234567-3" />
                </x-ui.field>

                <x-ui.field
                    :label="__('ui.gallery.sample_password_label')"
                    for="gallery_password"
                    error="Password must be at least 12 characters."
                >
                    <x-ui.input id="gallery_password" name="password" type="password" :invalid="true" value="secret123" />
                </x-ui.field>
            </div>
        </x-ui.card>

        {{-- Feedback, Badges, Status Pills --}}
        <x-ui.card :title="__('ui.gallery.feedback_section')">
            <div class="space-y-4">
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.status-pill status="draft" />
                    <x-ui.status-pill status="issued" />
                    <x-ui.status-pill status="partially_paid" />
                    <x-ui.status-pill status="paid" />
                    <x-ui.status-pill status="overdue" />
                    <x-ui.status-pill status="cancelled" />
                    <x-ui.status-pill status="locked" />
                    <x-ui.badge :count="12" tone="primary" />
                    <x-ui.badge tone="accent">Cambridge O Level</x-ui.badge>
                </div>

                <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                    <x-ui.alert tone="info" title="Notice">
                        Term 1 date sheet is published for classes 9 and 10.
                    </x-ui.alert>
                    <x-ui.alert tone="success" title="Saved" :dismissable="true">
                        Fee voucher V-2026-11-000412 recorded.
                    </x-ui.alert>
                    <x-ui.alert tone="warning" title="Attention">
                        3 sections have unmarked attendance today.
                    </x-ui.alert>
                    <x-ui.alert tone="danger" title="Error">
                        Unable to reach SMS gateway. Retrying in 5 minutes.
                    </x-ui.alert>
                </div>
            </div>
        </x-ui.card>

        {{-- Table, Money, Date --}}
        <x-ui.card :title="__('ui.gallery.data_section')" padding="none">
            <x-ui.table caption="Sample fee vouchers">
                @slot('head')
                    <tr>
                        <th class="px-4 py-3 text-start">{{ __('ui.nav_groups.students') }}</th>
                        <th class="px-4 py-3 text-start">Due date</th>
                        <th class="px-4 py-3 text-end">Amount</th>
                        <th class="px-4 py-3 text-start">Status</th>
                    </tr>
                @endslot

                <tr>
                    <td>
                        <div class="font-medium text-ink">{{ __('ui.gallery.sample_student') }}</div>
                        <div class="text-xs text-ink-muted" lang="ur" dir="rtl">{{ __('ui.gallery.sample_urdu_name') }} · @number(9)</div>
                    </td>
                    <td><x-ui.date value="2026-11-24 09:05:00" format="date" /></td>
                    <td class="text-end"><x-ui.money amount="8500.50" /></td>
                    <td><x-ui.status-pill status="partially_paid" /></td>
                </tr>
                <tr>
                    <td>
                        <div class="font-medium text-ink">Bilal Hussain</div>
                        <div class="text-xs text-ink-muted">Roll #@number(1042)</div>
                    </td>
                    <td><x-ui.date value="2026-11-24 09:05:00" format="datetime" /></td>
                    <td class="text-end"><x-ui.money amount="-500.00" /></td>
                    <td><x-ui.status-pill status="paid" /></td>
                </tr>
            </x-ui.table>
        </x-ui.card>

        {{-- Overlays, Empty States, Skeletons --}}
        <x-ui.card :title="__('ui.gallery.overlays_section')">
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.modal title="Sample modal">
                    @slot('trigger')
                        <x-ui.button variant="secondary">{{ __('ui.gallery.open_modal') }}</x-ui.button>
                    @endslot
                    <p class="text-sm text-ink-muted">Keyboard-trapped modal dialog using D09 overlay and surface tokens.</p>
                    @slot('footer')
                        <x-ui.button variant="secondary" x-on:click="close">{{ __('ui.close') }}</x-ui.button>
                    @endslot
                </x-ui.modal>

                <x-ui.confirm-dialog
                    :level="2"
                    title="Reverse payment R-2026-004512?"
                    description="After this, the voucher shows Rs 8,500 outstanding."
                >
                    @slot('trigger')
                        <x-ui.button variant="secondary">{{ __('ui.gallery.open_confirm_l2') }}</x-ui.button>
                    @endslot
                </x-ui.confirm-dialog>

                <x-ui.confirm-dialog
                    :level="3"
                    title="Cancel 214 draft vouchers?"
                    confirmText="214"
                >
                    @slot('trigger')
                        <x-ui.button variant="danger">{{ __('ui.gallery.open_confirm_l3') }}</x-ui.button>
                    @endslot
                </x-ui.confirm-dialog>
            </div>

            <div class="mt-6 grid grid-cols-1 gap-4 md:grid-cols-3">
                <x-ui.empty-state variant="empty" />
                <x-ui.empty-state variant="filtered" />
                <x-ui.skeleton shape="tile" />
            </div>
        </x-ui.card>
    </div>
@endcomponent

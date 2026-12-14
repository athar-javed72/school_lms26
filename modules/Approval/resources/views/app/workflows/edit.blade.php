@component('layouts.app', ['title' => __('approval::screens.workflows.edit')])
    <x-ui.page-header :title="__('approval::screens.workflows.edit')" :description="$workflow->request_type.' v'.$workflow->version" />

    <form method="post" action="{{ route('app.approval.workflows.update', $workflow->uuid) }}" class="max-w-3xl space-y-6" x-data="{ steps: {{ Js::from($workflow->steps->map(fn ($s) => [
        'name' => $s->name,
        'resolver_type' => $s->resolver_type,
        'mode' => $s->mode->value,
        'condition' => $s->condition,
    ])->values()) }} }">
        @csrf
        @method('PUT')

        <x-ui.field :label="__('approval::screens.workflows.name')" for="name">
            <x-ui.input id="name" name="name" :value="old('name', $workflow->name)" />
        </x-ui.field>

        <template x-for="(step, index) in steps" :key="index">
            <div class="rounded-md border border-border p-4">
                <div class="mb-3 flex gap-2">
                    <x-ui.button type="button" size="sm" variant="secondary" x-on:click="if (index > 0) { const t = steps[index-1]; steps[index-1]=steps[index]; steps[index]=t }" x-bind:aria-label="'{{ __('approval::screens.workflows.move_up') }}'">{{ __('approval::screens.workflows.move_up') }}</x-ui.button>
                    <x-ui.button type="button" size="sm" variant="secondary" x-on:click="if (index < steps.length-1) { const t = steps[index+1]; steps[index+1]=steps[index]; steps[index]=t }" x-bind:aria-label="'{{ __('approval::screens.workflows.move_down') }}'">{{ __('approval::screens.workflows.move_down') }}</x-ui.button>
                </div>
                <div class="grid gap-3">
                    <input type="text" class="h-11 rounded-md border border-border-strong bg-surface px-3 text-sm" :name="'steps['+index+'][name]'" x-model="step.name" required>
                    <select class="h-11 rounded-md border border-border-strong bg-surface px-3 text-sm" :name="'steps['+index+'][resolver_type]'" x-model="step.resolver_type" required>
                        @foreach ($resolvers as $resolver)
                            <option value="{{ $resolver }}">{{ $resolver }}</option>
                        @endforeach
                    </select>
                    <select class="h-11 rounded-md border border-border-strong bg-surface px-3 text-sm" :name="'steps['+index+'][mode]'" x-model="step.mode">
                        <option value="any">{{ __('approval::enums.step_mode.any') }}</option>
                        <option value="all">{{ __('approval::enums.step_mode.all') }}</option>
                    </select>
                    <x-ui.field :label="__('approval::screens.workflows.sla')">
                        <x-ui.input disabled :value="__('approval::screens.workflows.sla_disabled')" />
                    </x-ui.field>
                </div>
            </div>
        </template>

        <x-ui.button type="button" variant="secondary" x-on:click="steps.push({name:'Step', resolver_type:'principal_of_branch', mode:'any', condition:null})">
            {{ __('approval::screens.workflows.add_step') }}
        </x-ui.button>

        <div>
            <x-ui.button type="submit">{{ __('approval::screens.workflows.save') }}</x-ui.button>
        </div>
    </form>
@endcomponent

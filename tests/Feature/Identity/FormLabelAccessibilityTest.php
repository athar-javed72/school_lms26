<?php

declare(strict_types=1);

use Modules\Identity\Models\User;
use Tests\Support\TwoTenantFixture;

/**
 * @return list<string>
 */
function unlabeledControls(string $html): array
{
    $document = new DOMDocument;
    @$document->loadHTML($html);
    $xpath = new DOMXPath($document);
    $unlabeled = [];

    foreach ($xpath->query('//input[@name]|//select[@name]|//textarea[@name]') as $node) {
        if (! $node instanceof DOMElement) {
            continue;
        }

        $type = strtolower((string) $node->getAttribute('type'));
        if (in_array($type, ['hidden', 'submit', 'button', 'image', 'reset'], true)) {
            continue;
        }

        $id = trim((string) $node->getAttribute('id'));
        $aria = trim((string) $node->getAttribute('aria-label'));
        $ariaLabelledBy = trim((string) $node->getAttribute('aria-labelledby'));

        if ($aria !== '' || $ariaLabelledBy !== '') {
            continue;
        }

        if ($id !== '') {
            $labels = $xpath->query(sprintf('//label[@for="%s"]', addcslashes($id, '"\\')));
            if ($labels !== false && $labels->length > 0) {
                continue;
            }
        }

        $parent = $node->parentNode;
        $wrapped = false;
        while ($parent instanceof DOMElement) {
            if (strtolower($parent->tagName) === 'label') {
                $wrapped = true;
                break;
            }
            $parent = $parent->parentNode;
        }
        if ($wrapped) {
            continue;
        }

        $unlabeled[] = $node->getAttribute('name').($id !== '' ? "#{$id}" : '');
    }

    return $unlabeled;
}

beforeEach(function (): void {
    ensureIdentityPermissionsSynced();
});

it('associates a visible label with every input on auth and identity self-service screens', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;

    $pages = [
        $this->get("http://{$host}/login")->assertOk()->getContent(),
        $this->get("http://{$host}/otp")->assertOk()->getContent(),
        $this->get("http://{$host}/otp/verify")->assertOk()->getContent(),
        $this->get("http://{$host}/password/forgot")->assertOk()->getContent(),
    ];

    $user = actingAsRole('org_owner', organization: $fixture->orgA, branch: $fixture->tenantA['branch1']);
    $authUser = User::query()->withoutGlobalScopes()->findOrFail($user->id);
    $this->actingAs($authUser);

    $pages[] = $this->get("http://{$host}/app/identity/profile")->assertOk()->getContent();
    $pages[] = $this->get("http://{$host}/app/identity/password")->assertOk()->getContent();
    $pages[] = $this->get("http://{$host}/app/identity/two-factor")->assertOk()->getContent();
    $pages[] = $this->get("http://{$host}/app/identity/users/create")->assertOk()->getContent();

    foreach ($pages as $html) {
        expect(unlabeledControls((string) $html))->toBe([]);
    }
});

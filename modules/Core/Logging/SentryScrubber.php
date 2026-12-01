<?php

declare(strict_types=1);

namespace Modules\Core\Logging;

use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\UserDataBag;

final class SentryScrubber
{
    public static function beforeSend(Event $event, ?EventHint $hint = null): Event
    {
        return self::scrubEvent($event);
    }

    public static function beforeSendTransaction(Event $transaction): Event
    {
        return self::scrubEvent($transaction);
    }

    public static function beforeBreadcrumb(Breadcrumb $breadcrumb): Breadcrumb
    {
        $message = $breadcrumb->getMessage();
        if ($message !== null) {
            $scrubbedMessage = SensitiveDataScrubber::scrubString($message);
            if ($scrubbedMessage !== $message) {
                $breadcrumb = $breadcrumb->withMessage($scrubbedMessage);
            }
        }

        foreach ($breadcrumb->getMetadata() as $key => $value) {
            if (SensitiveDataScrubber::isSensitiveKey($key)) {
                $breadcrumb = $breadcrumb->withMetadata($key, SensitiveDataScrubber::REDACTED);
            } else {
                $breadcrumb = $breadcrumb->withMetadata($key, SensitiveDataScrubber::scrubValue($value));
            }
        }

        return $breadcrumb;
    }

    private static function scrubEvent(Event $event): Event
    {
        $message = $event->getMessage();
        if ($message !== null) {
            $params = [];
            foreach ($event->getMessageParams() as $param) {
                $params[] = SensitiveDataScrubber::scrubString($param);
            }

            $formatted = $event->getMessageFormatted();
            $event->setMessage(
                SensitiveDataScrubber::scrubString($message),
                $params,
                $formatted !== null ? SensitiveDataScrubber::scrubString($formatted) : null,
            );
        }

        /** @var array<string, string> $tags */
        $tags = [];
        foreach ($event->getTags() as $key => $value) {
            $tags[$key] = SensitiveDataScrubber::isSensitiveKey($key)
                ? SensitiveDataScrubber::REDACTED
                : SensitiveDataScrubber::scrubString($value);
        }
        $event->setTags($tags);

        /** @var array<string, mixed> $extra */
        $extra = SensitiveDataScrubber::scrubArray($event->getExtra());
        $event->setExtra($extra);

        foreach ($event->getContexts() as $contextName => $contextData) {
            /** @var array<string, mixed> $scrubbedContext */
            $scrubbedContext = SensitiveDataScrubber::scrubArray($contextData);
            $event->setContext($contextName, $scrubbedContext);
        }

        $request = $event->getRequest();
        if ($request !== []) {
            unset($request['data']);
            /** @var array<string, mixed> $scrubbedRequest */
            $scrubbedRequest = SensitiveDataScrubber::scrubArray($request);
            $event->setRequest($scrubbedRequest);
        }

        $user = $event->getUser();
        if ($user !== null) {
            // D12 12.10: Sentry user context sends only IDs; never email, username, IP, or metadata.
            $userId = $user->getId();
            $event->setUser($userId !== null ? new UserDataBag($userId) : null);
        }

        $exceptions = $event->getExceptions();
        if ($exceptions !== []) {
            foreach ($exceptions as $exception) {
                $exception->setValue(SensitiveDataScrubber::scrubString($exception->getValue()));
            }
            $event->setExceptions($exceptions);
        }

        $breadcrumbs = $event->getBreadcrumbs();
        if ($breadcrumbs !== []) {
            $event->setBreadcrumb(array_map(
                static fn (Breadcrumb $breadcrumb): Breadcrumb => self::beforeBreadcrumb($breadcrumb),
                $breadcrumbs,
            ));
        }

        return $event;
    }
}

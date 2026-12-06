<?php

declare(strict_types=1);

return [
    'submit_forbidden' => 'You do not have permission to submit this approval type.',
    'payload_invalid' => 'The approval payload is invalid: :errors',
    'no_applicable_steps' => 'No workflow steps apply to this request.',
    'no_assignees' => 'No eligible approvers could be resolved for this step.',
    'invalid_decision' => 'That decision is not allowed.',
    'not_pending' => 'This request is not waiting for a decision.',
    'comment_required' => 'A comment is required when rejecting or returning a request.',
    'decide_forbidden' => 'You do not have permission to decide this request.',
    'sod_blocked' => 'Separation of duties rule :rule_id blocks this action.',
    'no_active_step' => 'There is no active approval step.',
    'not_assignee' => 'You are not an assignee for the current step.',
    'not_returned' => 'Only returned requests can be resubmitted.',
    'resubmit_forbidden' => 'Only the requester can resubmit.',
    'cannot_withdraw' => 'This request cannot be withdrawn.',
    'withdraw_forbidden' => 'Only the requester can withdraw.',
    'delegate_self' => 'You cannot delegate approvals to yourself.',
    'delegation_dates' => 'Delegation end date must be on or after the start date.',
    'delegation_reason_required' => 'A reason is required for delegation.',
    'not_bulk_approvable' => 'This request type does not allow bulk approve.',
    'unknown_type' => 'Unknown approval type.',
    'workflow_steps_required' => 'At least one workflow step is required.',
    'resolver_unregistered' => 'Resolver :resolver is not registered.',
    'workflow_missing' => 'The workflow for this request is missing.',
    'period_not_locked' => 'The period is not locked.',
    'period_module_mismatch' => 'The module does not match the period lock.',
    'period_lock_not_found' => 'The period lock was not found.',
    'snapshot_changed' => 'A target record changed since submission (:type).',
    'not_found' => 'Approval request not found.',
];

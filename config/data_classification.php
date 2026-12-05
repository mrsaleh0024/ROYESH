<?php

/*
|--------------------------------------------------------------------------
| Data classification
|--------------------------------------------------------------------------
|
| Every application table and column must be classified here. The
| DataClassification service treats anything that is missing as
| "internal" (fail-closed), and only "safe" columns are eligible for
| future AI/export use.
|
| Classifications:
|   safe       - non-sensitive, may be exported to approved AI services.
|   internal   - operational data. Never exported by default.
|   pii        - personal data. Never exported; redacted in activity logs.
|   credential - passwords, tokens and other secrets. Never exported and
|                never written to activity changes.
|
| Framework/infrastructure tables are excluded explicitly. Excluded
| tables are also never exported to AI services.
|
*/

return [
    'default' => 'internal',

    'excluded_tables' => [
        'cache' => 'Framework cache storage.',
        'cache_locks' => 'Framework cache lock storage.',
        'failed_jobs' => 'Framework queue failure storage.',
        'job_batches' => 'Framework queue batch metadata.',
        'jobs' => 'Framework queue storage.',
        'migrations' => 'Framework migration bookkeeping.',
        'model_has_permissions' => 'Spatie permission package pivot table.',
        'model_has_roles' => 'Spatie permission package pivot table.',
        'permissions' => 'Spatie permission package table.',
        'role_has_permissions' => 'Spatie permission package pivot table.',
        'roles' => 'Spatie permission package table.',
        'sessions' => 'Framework session storage (may contain credentials and PII).',
    ],

    'tables' => [
        'assistant_settings' => ['id' => 'internal', 'api_key' => 'credential', 'embedding_api_key' => 'credential', 'connections' => 'internal', 'active_embedding_profile' => 'internal', 'last_sync_at' => 'internal'],
        'assistant_conversations' => ['id' => 'internal', 'title' => 'pii', 'initial_request_id' => 'internal', 'page_context' => 'internal', 'user_id' => 'internal', 'greenhouse_id' => 'internal', 'created_at' => 'internal', 'updated_at' => 'internal'],
        'assistant_messages' => ['id' => 'internal', 'conversation_id' => 'internal', 'request_id' => 'internal', 'role' => 'internal', 'content' => 'pii', 'created_at' => 'internal', 'updated_at' => 'internal'],
        'assistant_sources' => [
            'id' => 'internal', 'kind' => 'internal', 'record_id' => 'internal', 'greenhouse_id' => 'internal',
            'facts' => 'internal', 'fingerprint' => 'internal', 'embedding' => 'internal',
            'excluded' => 'internal', 'eligible' => 'internal', 'confirmed_by' => 'internal',
            'retry_after' => 'internal', 'embedding_profile' => 'internal', 'pending_embedding' => 'internal', 'pending_profile' => 'internal', 'embedding_error' => 'internal', 'embedding_recovered_at' => 'internal', 'created_at' => 'internal', 'updated_at' => 'internal',
        ],
        'assistant_usage' => [
            'id' => 'internal', 'user_id' => 'internal', 'operation' => 'internal', 'model' => 'internal',
            'input_tokens' => 'internal', 'output_tokens' => 'internal', 'successful' => 'internal', 'error_code' => 'internal', 'duration_ms' => 'internal', 'created_at' => 'internal',
        ],
        'reports' => [
            'id' => 'safe', 'greenhouse_id' => 'safe', 'customer_id' => 'internal', 'author_id' => 'internal',
            'created_at' => 'safe', 'updated_at' => 'safe',
        ],
        'report_versions' => [
            'id' => 'safe', 'report_id' => 'safe', 'number' => 'safe', 'visit_id' => 'safe',
            'report_date' => 'safe', 'finalized_by' => 'internal', 'content' => 'pii', 'finalized_at' => 'safe',
            'created_at' => 'safe', 'updated_at' => 'safe',
        ],
        'report_links' => [
            'id' => 'internal', 'report_version_id' => 'internal', 'token' => 'credential',
            'code_fingerprint' => 'credential', 'code' => 'credential', 'mobile' => 'pii',
            'recipient_id' => 'internal', 'expires_at' => 'internal',
            'revoked_at' => 'internal', 'last_sms_at' => 'internal', 'created_at' => 'internal', 'updated_at' => 'internal',
        ],
        'report_branding' => ['id' => 'internal', 'assets' => 'pii'],
        'visits' => [
            'id' => 'safe', 'greenhouse_id' => 'safe', 'expert_id' => 'internal',
            'type' => 'safe', 'status' => 'safe', 'scheduled_at' => 'safe', 'visited_at' => 'safe',
            'urgency_reason' => 'internal', 'summary' => 'internal', 'recommendation' => 'internal', 'schedule_note' => 'internal',
            'finalized_at' => 'safe', 'created_at' => 'safe', 'updated_at' => 'safe',
            'follow_up_issue_id' => 'safe', 'follow_up_action_id' => 'safe',
        ],
        'zone_visit' => ['visit_id' => 'safe', 'zone_id' => 'safe'],
        'cycle_visit' => ['visit_id' => 'safe', 'cycle_id' => 'safe'],
        'visit_issues' => [
            'id' => 'safe', 'visit_id' => 'safe', 'greenhouse_id' => 'safe', 'zone_id' => 'safe', 'cycle_id' => 'safe',
            'title' => 'internal', 'description' => 'internal', 'status' => 'safe', 'created_at' => 'safe', 'updated_at' => 'safe',
        ],
        'visit_actions' => [
            'id' => 'safe', 'visit_issue_id' => 'safe', 'expert_id' => 'internal', 'title' => 'internal',
            'description' => 'internal', 'due_on' => 'safe', 'status' => 'safe', 'result' => 'internal',
            'created_at' => 'safe', 'updated_at' => 'safe',
            'performed_on' => 'internal', 'evaluated_on' => 'internal', 'outcome' => 'internal',
        ],
        'visit_entries' => [
            'id' => 'safe', 'visit_id' => 'safe', 'zone_id' => 'safe', 'cycle_id' => 'safe', 'kind' => 'safe',
            'title' => 'internal', 'sample_code' => 'internal', 'description' => 'internal',
            'created_at' => 'safe', 'updated_at' => 'safe', 'lab_test' => 'internal', 'lab_result' => 'internal',
        ],
        'visit_photos' => [
            'id' => 'internal', 'visit_id' => 'internal', 'visit_issue_id' => 'internal', 'visit_entry_id' => 'internal',
            'path' => 'internal', 'mime' => 'internal', 'created_at' => 'internal', 'updated_at' => 'internal',
        ],
        'visit_revisions' => [
            'id' => 'internal', 'visit_id' => 'internal', 'user_id' => 'internal', 'event' => 'internal',
            'before' => 'internal', 'after' => 'internal', 'created_at' => 'internal',
        ],
        'users' => [
            'id' => 'safe',
            'name' => 'pii',
            'mobile' => 'pii',
            'mobile_verified_at' => 'internal',
            'password' => 'credential',
            'status' => 'internal',
            'remember_token' => 'credential',
            'workspace_permissions' => 'internal',
            'invitation_hash' => 'credential',
            'invitation_expires_at' => 'internal',
            'created_at' => 'safe',
            'updated_at' => 'safe',
            'deleted_at' => 'internal',
        ],
        'greenhouse_user' => [
            'user_id' => 'internal',
            'greenhouse_id' => 'internal',
        ],
        'expert_profiles' => [
            'id' => 'safe',
            'user_id' => 'internal',
            'specialty' => 'internal',
            'license_number' => 'pii',
            'experience_years' => 'safe',
            'created_at' => 'safe',
            'updated_at' => 'safe',
        ],
        'code_sequences' => [
            'name' => 'internal',
            'last_value' => 'safe',
            'updated_at' => 'safe',
        ],
        'catalog_items' => [
            'id' => 'safe',
            'type' => 'safe',
            'parent_id' => 'safe',
            'parent_key' => 'safe',
            'slug' => 'internal',
            'source_ref' => 'safe',
            'label_fa' => 'internal',
            'label_en' => 'internal',
            'location_context' => 'internal',
            'location_ambiguous' => 'safe',
            'normalized_label' => 'internal',
            'identity_key' => 'internal',
            'status' => 'safe',
            'source' => 'safe',
            'is_common' => 'safe',
            'sort_order' => 'safe',
            'meta' => 'internal',
            'merged_into_id' => 'safe',
            'created_by' => 'internal',
            'reviewed_by' => 'internal',
            'reviewed_at' => 'internal',
            'created_at' => 'safe',
            'updated_at' => 'safe',
        ],
        'customers' => [
            'id' => 'safe',
            'customer_code' => 'safe',
            'full_name' => 'pii',
            'customer_type' => 'safe',
            'company_name' => 'pii',
            'national_id' => 'pii',
            'mobile' => 'pii',
            'phone' => 'pii',
            'email' => 'pii',
            'province_id' => 'safe',
            'city_id' => 'safe',
            'address' => 'pii',
            'status' => 'safe',
            'registered_via' => 'safe',
            'notes' => 'internal',
            'search_text' => 'internal',
            'created_by' => 'internal',
            'updated_by' => 'internal',
            'created_at' => 'safe',
            'updated_at' => 'safe',
            'deleted_at' => 'internal',
        ],
        'customer_greenhouse' => [
            'customer_id' => 'internal',
            'greenhouse_id' => 'internal',
        ],
        'greenhouse_schedules' => [
            'id' => 'internal', 'greenhouse_id' => 'internal', 'customer_id' => 'internal', 'actor_id' => 'internal',
            'kind' => 'internal', 'status' => 'internal', 'title' => 'internal', 'message' => 'internal',
            'scheduled_at' => 'internal', 'processed_at' => 'internal', 'created_at' => 'internal', 'updated_at' => 'internal',
        ],
        'sms_templates' => [
            'id' => 'internal', 'name' => 'internal', 'body' => 'internal', 'default_key' => 'internal',
            'created_at' => 'internal', 'updated_at' => 'internal',
        ],
        'customer_user' => [
            'id' => 'safe',
            'customer_id' => 'safe',
            'user_id' => 'internal',
            'is_primary' => 'safe',
            'created_at' => 'safe',
            'updated_at' => 'safe',
        ],
        'greenhouses' => [
            'contact_mobile' => 'pii',
            'id' => 'safe',
            'greenhouse_code' => 'safe',
            'customer_id' => 'safe',
            'responsible_expert_id' => 'internal',
            'name' => 'internal',
            'province_id' => 'safe',
            'city_id' => 'safe',
            'address' => 'pii',
            'latitude' => 'pii',
            'longitude' => 'pii',
            'altitude_m' => 'safe',
            'area_m2' => 'safe',
            'structure_type_id' => 'safe',
            'cultivation_type_id' => 'safe',
            'commissioned_on' => 'safe',
            'status' => 'safe',
            'notes' => 'internal',
            'completeness_percent' => 'safe',
            'search_text' => 'internal',
            'created_by' => 'internal',
            'updated_by' => 'internal',
            'created_at' => 'safe',
            'updated_at' => 'safe',
            'deleted_at' => 'internal',
        ],
        'greenhouse_options' => [
            'greenhouse_id' => 'safe',
            'catalog_item_id' => 'safe',
            'created_at' => 'safe',
            'updated_at' => 'safe',
        ],
        'zones' => [
            'id' => 'safe',
            'greenhouse_id' => 'safe',
            'code' => 'safe',
            'name' => 'internal',
            'zone_type_id' => 'safe',
            'area_m2' => 'safe',
            'capacity_plants' => 'safe',
            'status' => 'safe',
            'notes' => 'internal',
            'created_by' => 'internal',
            'updated_by' => 'internal',
            'created_at' => 'safe',
            'updated_at' => 'safe',
            'deleted_at' => 'internal',
        ],
        'zone_equipment' => [
            'id' => 'safe',
            'zone_id' => 'safe',
            'equipment_id' => 'safe',
            'quantity' => 'safe',
            'notes' => 'internal',
            'created_at' => 'safe',
            'updated_at' => 'safe',
        ],
        'cultivation_cycles' => [
            'id' => 'safe',
            'cycle_code' => 'safe',
            'greenhouse_id' => 'safe',
            'zone_id' => 'safe',
            'crop_id' => 'safe',
            'variety_id' => 'safe',
            'substrate_id' => 'safe',
            'substrate_details' => 'internal',
            'planting_date' => 'safe',
            'expected_harvest_date' => 'safe',
            'harvest_started_on' => 'safe',
            'harvest_ended_on' => 'safe',
            'plant_count' => 'safe',
            'planted_area_m2' => 'safe',
            'status' => 'safe',
            'total_yield_kg' => 'safe',
            'notes' => 'internal',
            'created_by' => 'internal',
            'updated_by' => 'internal',
            'created_at' => 'safe',
            'updated_at' => 'safe',
            'deleted_at' => 'internal',
        ],
        'correction_requests' => [
            'id' => 'safe',
            'greenhouse_id' => 'safe',
            'cultivation_cycle_id' => 'safe',
            'requested_by' => 'internal',
            'details' => 'internal',
            'status' => 'safe',
            'resolved_by' => 'internal',
            'resolved_at' => 'internal',
            'resolution' => 'internal',
            'created_at' => 'safe',
            'updated_at' => 'safe',
        ],
        'activities' => [
            'id' => 'safe',
            'occurred_at' => 'safe',
            'actor_id' => 'internal',
            'actor_role' => 'internal',
            'event' => 'safe',
            'subject_type' => 'safe',
            'subject_id' => 'safe',
            'customer_id' => 'safe',
            'greenhouse_id' => 'safe',
            'description' => 'internal',
            'changes' => 'internal',
            'ip_address' => 'pii',
        ],
    ],

    /*
    |----------------------------------------------------------------------
    | Activity change keys
    |----------------------------------------------------------------------
    |
    | Activity payloads are not always plain table columns. These keys are
    | used by the logger for nested structures. "container" means recurse
    | into the value and redact its leaves; unknown keys fail closed to
    | "internal".
    |
    */
    'activity_change_keys' => [
        'old' => 'container',
        'new' => 'container',
        'options' => 'safe',
        'equipment' => 'container',
        'merge' => 'container',
        'id' => 'safe',
        'equipment_id' => 'safe',
        'quantity' => 'safe',
        'slug' => 'internal',
        'catalog_item_id' => 'safe',
        'notes' => 'internal',
    ],

    'credential_keys' => [
        'api_key',
        'api_token',
        'authorization',
        'otp',
        'otp_code',
        'password',
        'password_confirmation',
        'remember_token',
        'secret',
        'token',
        'two_factor_recovery_codes',
        'two_factor_secret',
    ],

    'sensitive_keys' => [
        'address',
        'company_name',
        'email',
        'full_name',
        'ip_address',
        'latitude',
        'license_number',
        'longitude',
        'mobile',
        'national_id',
        'phone',
    ],
];

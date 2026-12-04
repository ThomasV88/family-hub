<?php

namespace App\Audit;

use App\Access\Module;

enum AuditEvent: string
{
    case LoginSuccess = 'login_success';
    case LoginFailed = 'login_failed';
    case Lockout = 'lockout';
    case PasswordReset = 'password_reset';
    case AdminCreated = 'admin_created';
    case InviteCreated = 'invite_created';
    case InviteResent = 'invite_resent';
    case InviteRevoked = 'invite_revoked';
    case InviteAccepted = 'invite_accepted';
    case PermissionChanged = 'permission_changed';
    case SessionRevoked = 'session_revoked';
    case SessionRevokedAll = 'session_revoked_all';
    case GoogleLinked = 'google_linked';
    case AccessDenied = 'access_denied';
    case HealthRead = 'health_read';
    case HealthWrite = 'health_write';
    case FinanceRead = 'finance_read';
    case FinanceWrite = 'finance_write';
    case FinanceVisibilityChanged = 'finance_visibility_changed';
    case FinanceAdminSelfAdded = 'finance_admin_self_added';
    case FinanceCategoryChanged = 'finance_category_changed';
    case TwoFactorEnabled = 'two_factor_enabled';
    case TwoFactorDisabled = 'two_factor_disabled';
    case RecoveryCodesRegenerated = 'recovery_codes_regenerated';
    case RecoveryCodeUsed = 'recovery_code_used';
    case PasskeyAdded = 'passkey_added';
    case PasskeyRenamed = 'passkey_renamed';
    case PasskeyRemoved = 'passkey_removed';
    case SecondFactorFailed = 'second_factor_failed';
    case ReauthConfirmed = 'reauth_confirmed';
    case SecondFactorReset = 'second_factor_reset';
    case SecurityPolicyChanged = 'security_policy_changed';
    case MedicalSubjectCreated = 'medical_subject_created';
    case MedicalSubjectDeleted = 'medical_subject_deleted';
    case MedicalAccessChanged = 'medical_access_changed';
    case MedicalAdminSelfAdded = 'medical_admin_self_added';
    case MedicalExported = 'medical_exported';
    case MedicalConsentChanged = 'medical_consent_changed';
    case MedicalAiRunRequested = 'medical_ai_run_requested';
    case MedicalAiRunFinished = 'medical_ai_run_finished';
    case MedicalAiEntryDecided = 'medical_ai_entry_decided';
    case MedicalArchived = 'medical_archived';
    case MedicalRestored = 'medical_restored';
    case MedicalTextRemoved = 'medical_text_removed';
    case AiAgentSettingChanged = 'ai_agent_setting_changed';
    case AiBulkRunChanged = 'ai_bulk_run_changed';
    case MedicalUploadBatchChanged = 'medical_upload_batch_changed';
    case HelpTextChanged = 'help_text_changed';
    case ProfileChangedByOther = 'profile_changed_by_other';
    case ChildCreated = 'child_created';
    case ChildConverted = 'child_converted';
    case ShoppingListMailed = 'shopping_list_mailed';
    case ShoppingShareCreated = 'shopping_share_created';
    case ShoppingShareRevoked = 'shopping_share_revoked';
    case ShoppingShareFinished = 'shopping_share_finished';
    case ApiTokenCreated = 'api_token_created';
    case ApiTokenRevoked = 'api_token_revoked';
    case ApiTokensRevokedAll = 'api_tokens_revoked_all';
    case ApiCall = 'api_call';
    case ApiAccessChanged = 'api_access_changed';
    case ApiConsentRecorded = 'api_consent_recorded';
    case ApiTokensRevokedOnDemotion = 'api_tokens_revoked_on_demotion';
    case MemberApiAccessChanged = 'member_api_access_changed';
    case OauthClientRegistered = 'oauth_client_registered';
    case OauthConnected = 'oauth_connected';
    case OauthDisconnected = 'oauth_disconnected';
    case OauthGrantsRevoked = 'oauth_grants_revoked';
    case OauthRefreshReuse = 'oauth_refresh_reuse';

    /** UI filter groups, in display order. */
    public const GROUPS = ['login', 'login_failed', 'invite', 'permission', 'session_revoked', 'health', 'finance', 'account', 'security'];

    /** The `<module>_read` / `<module>_write` event for an audited module. */
    public static function forModule(Module $module, bool $write): self
    {
        return match ($module) {
            Module::Health => $write ? self::HealthWrite : self::HealthRead,
            Module::Finance => $write ? self::FinanceWrite : self::FinanceRead,
            default => throw new \InvalidArgumentException("Module {$module->value} is not audited."),
        };
    }

    /** Allowed meta keys for this event. */
    public function metaKeys(): array
    {
        return match ($this) {
            self::PermissionChanged => ['from', 'to'],
            self::InviteCreated, self::InviteResent, self::InviteRevoked, self::InviteAccepted => ['email', 'preset'],
            self::SessionRevoked => ['device'],
            self::AccessDenied => ['level'],
            self::FinanceVisibilityChanged => ['change', 'account'],
            self::FinanceAdminSelfAdded => ['account'],
            self::FinanceCategoryChanged => ['change'],
            self::SecondFactorFailed => ['method', 'context'],
            self::ReauthConfirmed => ['method'],
            self::SecurityPolicyChanged => ['setting', 'value'],
            self::HealthRead, self::HealthWrite => ['subject', 'document'],
            self::MedicalSubjectCreated, self::MedicalSubjectDeleted, self::MedicalAdminSelfAdded => ['subject'],
            self::MedicalAccessChanged => ['subject', 'change'],
            self::MedicalExported => ['subject', 'scope', 'format'],
            self::MedicalConsentChanged => ['subject', 'value'],
            self::MedicalAiRunRequested => ['subject', 'document', 'bulk'],
            self::MedicalAiRunFinished => ['subject', 'document', 'status', 'bulk'],
            self::MedicalAiEntryDecided => ['subject', 'document', 'decision'],
            self::MedicalArchived, self::MedicalRestored => ['subject', 'type', 'record'],
            // Ids only: which person's document lost its recognised text, never the text or the title.
            self::MedicalTextRemoved => ['subject', 'record'],
            self::AiAgentSettingChanged => ['agent', 'field', 'value'],
            self::AiBulkRunChanged => ['action', 'scope', 'count'],
            // Ids, the action and a count only: never a document title, file name or path.
            self::MedicalUploadBatchChanged => ['subject', 'batch', 'action', 'count'],
            // The help key and the locale codes that changed; never the text itself.
            self::HelpTextChanged => ['key', 'locales'],
            // Which part of a child's profile someone else changed (photo or name); never the name text.
            self::ProfileChangedByOther => ['field'],
            // How many addresses a list was e-mailed to; never the addresses.
            self::ShoppingListMailed => ['recipient_count'],
            // Ids only: never the token and never the name entered for the link.
            self::ShoppingShareCreated, self::ShoppingShareRevoked, self::ShoppingShareFinished => ['list', 'link'],
            // Ids and counts only: never the token and never the name entered for it.
            self::ApiTokenCreated => ['grant', 'holder', 'lifetime', 'scopes', 'sensitive'],
            self::ApiTokenRevoked => ['grant', 'holder'],
            self::ApiTokensRevokedAll => ['count'],
            // Ids and outcome only: never a payload, a token or a name. `via` is rest or mcp; `outcome` may also be replayed.
            // `creator` is the id of the member who created the token (differs from the actor when an admin made it for someone else).
            self::ApiCall => ['via', 'token', 'creator', 'client', 'capability', 'outcome', 'record', 'subject', 'document'],
            self::ApiAccessChanged => ['from', 'to'],
            // Ids and enums only: kind is recipes_ai_notice, health_ai_consent, health_ai_notice or health_ocr_notice; value is on, off or ack.
            self::ApiConsentRecorded => ['via', 'token', 'creator', 'kind', 'subject', 'value'],
            // Counts and ids only: all tokens revoked, and how many of them the demoted administrator had created for others.
            self::ApiTokensRevokedOnDemotion => ['holder', 'count', 'created'],
            // Ids and enums only (value is on or off): never a name.
            self::MemberApiAccessChanged => ['member', 'value'],
            // Never the client-supplied name, a redirect URI or a secret: platform is chatgpt, claude, local or other; source is dcr or manual.
            self::OauthClientRegistered => ['client', 'platform', 'source'],
            // Ids and counts only (scopes and sensitive mean the same as in ApiTokenCreated): never a code or a token.
            self::OauthConnected => ['grant', 'client', 'platform', 'scopes', 'sensitive'],
            self::OauthDisconnected => ['grant', 'holder', 'client'],
            // reason is api_access_off, demotion, disconnect_all or refresh_reuse.
            self::OauthGrantsRevoked => ['holder', 'count', 'reason'],
            self::OauthRefreshReuse => ['grant', 'client'],
            default => [],
        };
    }

    /** UI filter group. access_denied depends on the module it was denied for. */
    public function group(?string $module = null): string
    {
        return match ($this) {
            self::LoginSuccess => 'login',
            self::LoginFailed, self::Lockout => 'login_failed',
            self::InviteCreated, self::InviteResent, self::InviteRevoked, self::InviteAccepted => 'invite',
            self::PermissionChanged => 'permission',
            self::SessionRevoked, self::SessionRevokedAll => 'session_revoked',
            self::HealthRead, self::HealthWrite,
            self::MedicalSubjectCreated, self::MedicalSubjectDeleted, self::MedicalAccessChanged,
            self::MedicalAdminSelfAdded, self::MedicalExported, self::MedicalConsentChanged,
            self::MedicalAiRunRequested, self::MedicalAiRunFinished, self::MedicalAiEntryDecided,
            self::MedicalArchived, self::MedicalRestored, self::MedicalTextRemoved,
            self::AiAgentSettingChanged, self::AiBulkRunChanged, self::MedicalUploadBatchChanged => 'health',
            self::FinanceRead, self::FinanceWrite, self::FinanceVisibilityChanged, self::FinanceAdminSelfAdded, self::FinanceCategoryChanged => 'finance',
            self::AccessDenied => $module === 'finance' ? 'finance' : 'health',
            self::PasswordReset, self::AdminCreated, self::GoogleLinked, self::HelpTextChanged, self::ProfileChangedByOther, self::ChildCreated, self::ChildConverted, self::ShoppingListMailed,
            self::ShoppingShareCreated, self::ShoppingShareRevoked, self::ShoppingShareFinished => 'account',
            self::TwoFactorEnabled, self::TwoFactorDisabled, self::RecoveryCodesRegenerated, self::RecoveryCodeUsed,
            self::PasskeyAdded, self::PasskeyRenamed, self::PasskeyRemoved, self::SecondFactorFailed,
            self::ReauthConfirmed, self::SecondFactorReset, self::SecurityPolicyChanged,
            self::ApiTokenCreated, self::ApiTokenRevoked, self::ApiTokensRevokedAll, self::ApiAccessChanged, self::ApiTokensRevokedOnDemotion,
            self::MemberApiAccessChanged, self::OauthClientRegistered, self::OauthConnected, self::OauthDisconnected,
            self::OauthGrantsRevoked, self::OauthRefreshReuse => 'security',
            self::ApiCall, self::ApiConsentRecorded => match ($module) {
                'health' => 'health',
                'finance' => 'finance',
                default => 'security',
            },
        };
    }

    /**
     * Events stored for a filter group, plus whether access_denied rows belong to it.
     *
     * @return array{events: list<string>, deniedModule: ?string}
     */
    public static function eventsForGroup(string $group): array
    {
        $events = array_values(array_map(
            fn (self $e) => $e->value,
            array_filter(self::cases(), fn (self $e) => $e !== self::AccessDenied && $e->group() === $group),
        ));

        return ['events' => $events, 'deniedModule' => in_array($group, ['health', 'finance'], true) ? $group : null];
    }
}

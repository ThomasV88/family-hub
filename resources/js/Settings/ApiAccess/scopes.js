// Pure helpers for the API access scope picker. The server (ApiScopes, ApiTokenService) stays the authority:
// these only shape what the form sends and what it warns about.

const RANK = { none: 0, view: 1, edit: 2 };

/** { normal: [...], sensitive: [...] } from the catalogue ([{ module, sensitive, scopes }]), published order kept. */
export function groupModules(catalogue) {
    return {
        normal: catalogue.filter((m) => !m.sensitive),
        sensitive: catalogue.filter((m) => m.sensitive),
    };
}

export const isRead = (scope) => scope.endsWith(':read');
export const isWrite = (scope) => scope.endsWith(':write');
export const hasWrite = (selected) => selected.some(isWrite);

export function sensitiveScopes(catalogue) {
    return catalogue.filter((m) => m.sensitive).flatMap((m) => m.scopes);
}

/** The module part of a scope ("todo:write" -> "todo"). */
export const moduleOf = (scope) => scope.split(':')[0];

/** Ticking Write ticks Read of the same module; unticking Read unticks Write. Returns a new array. */
export function toggleScope(selected, scope, on) {
    const next = new Set(selected);
    const mod = moduleOf(scope);
    if (on) {
        next.add(scope);
        if (isWrite(scope)) next.add(`${mod}:read`);
    } else {
        next.delete(scope);
        if (isRead(scope)) next.delete(`${mod}:write`);
    }
    return [...next];
}

/** Scopes to send: the ticked ones, plus `delete` only when allowed and a Write scope is ticked. */
export function buildScopes(selected, allowDelete) {
    const scopes = [...selected];
    if (allowDelete && hasWrite(selected)) scopes.push('delete');
    return scopes;
}

/** True when an unlimited token carries any health or finance scope. */
export function unlimitedSensitive(selected, lifetime, catalogue) {
    const sensitive = new Set(sensitiveScopes(catalogue));
    return lifetime === 'unlimited' && selected.some((s) => sensitive.has(s));
}

/**
 * The hint for a scope row: 'none' (the admin has no access to the module), 'view_only' (a Write box while the admin can
 * only view) or '' (fine). The box stays selectable either way: scopes are not levels, the token simply gets 403.
 */
export function levelHint(scope, ownLevels) {
    const level = ownLevels?.[moduleOf(scope)] ?? 'none';
    if (RANK[level] === 0) return 'none';
    if ((isWrite(scope)) && RANK[level] < RANK.edit) return 'view_only';
    return '';
}

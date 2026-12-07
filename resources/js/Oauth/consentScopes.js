// Pure helpers for the OAuth consent screen. The server (ConsentScopes, plan 18-08) stays the authority and
// re-validates whatever is posted: these only shape the starting selection, the convenience links between boxes and
// what is sent.
//
// Shapes (props contract of Oauth/Authorize):
//   modules: [{ key, sensitive, level, read: { scope, default, available }, write: { scope, default, available } }]
//   extras:  { healthDocuments: { scope, default, available }, delete: { scope, default } }

const writeScopes = (modules) => modules.map((m) => m.write.scope);
const readScopes = (modules) => modules.map((m) => m.read.scope);

export const groupModules = (modules) => ({
    normal: modules.filter((m) => !m.sensitive),
    sensitive: modules.filter((m) => m.sensitive),
});

/** Scopes ticked at the start: every `default` flag that is also available. Delete is never part of it. */
export function initialSelection(modules, extras) {
    const out = [];
    for (const m of modules) {
        for (const box of [m.read, m.write]) if (box.default && box.available) out.push(box.scope);
    }
    const docs = extras?.healthDocuments;
    if (docs?.default && docs.available) out.push(docs.scope);
    return out;
}

const moduleOfScope = (modules, scope) => modules.find((m) => m.read.scope === scope || m.write.scope === scope);

/** Ticking Write ticks Read of the same module; unticking Read unticks Write. Returns a new array. */
export function toggleScope(selected, modules, scope, on) {
    const next = new Set(selected);
    const mod = moduleOfScope(modules, scope);
    if (on) {
        next.add(scope);
        if (mod && scope === mod.write.scope && mod.read.available) next.add(mod.read.scope);
    } else {
        next.delete(scope);
        if (mod && scope === mod.read.scope) next.delete(mod.write.scope);
    }
    return [...next];
}

export const hasWrite = (selected, modules) => {
    const writes = new Set(writeScopes(modules));
    return selected.some((s) => writes.has(s));
};

/** Delete is only valid together with a Write scope. */
export const canDelete = (selected, modules) => hasWrite(selected, modules);

/** Health or finance scopes (including health documents) among the selected ones. */
export function hasSensitive(selected, modules, extras) {
    const sensitive = new Set(modules.filter((m) => m.sensitive).flatMap((m) => [m.read.scope, m.write.scope]));
    if (extras?.healthDocuments) sensitive.add(extras.healthDocuments.scope);
    return selected.some((s) => sensitive.has(s));
}

/** Allow needs at least one module scope. */
export const hasModuleScope = (selected, modules) => {
    const all = new Set([...readScopes(modules), ...writeScopes(modules)]);
    return selected.some((s) => all.has(s));
};

/** True when the confirmation step will be asked for: any sensitive scope or delete. */
export const needsReauth = (selected, modules, extras, allowDelete) =>
    hasSensitive(selected, modules, extras) || (allowDelete && canDelete(selected, modules));

/** The list to post: ticked scopes that are available, plus `delete` only with a Write scope. */
export function scopesToSubmit(selected, modules, extras, allowDelete) {
    const available = new Set([
        ...modules.flatMap((m) => [m.read, m.write]).filter((b) => b.available).map((b) => b.scope),
        ...(extras?.healthDocuments?.available ? [extras.healthDocuments.scope] : []),
    ]);
    const scopes = selected.filter((s) => available.has(s));
    if (allowDelete && hasWrite(scopes, modules) && extras?.delete) scopes.push(extras.delete.scope);
    return scopes;
}

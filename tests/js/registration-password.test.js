import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.document = { querySelectorAll: () => [] };
const { registrationPasswordErrors } = await import('../../resources/js/registration-password.js');

test('requires eight characters and matching confirmation', () => {
    assert.ok(registrationPasswordErrors('short', 'short', true).password);
    assert.ok(registrationPasswordErrors('password1', 'password2', true).confirmation);
    assert.deepEqual(registrationPasswordErrors('password1', 'password1', true), {});
});

test('allows an empty optional password but validates partial entries', () => {
    assert.deepEqual(registrationPasswordErrors('', '', false), {});
    assert.ok(registrationPasswordErrors('password1', '', false).confirmation);
    assert.ok(registrationPasswordErrors('', 'password1', false).password);
});

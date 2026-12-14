import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
const js=await readFile(new URL('../club-plans.js',import.meta.url),'utf8');
const {preferredReceiptEmail:f}=await import('data:text/javascript;base64,'+Buffer.from(js).toString('base64'));
assert.equal(f({linked_receipt_email:'linked@example.test',receipt_email_suggestion:'old@example.test'}),'linked@example.test');
assert.equal(f({receipt_email_suggestion:'old@example.test'}),'old@example.test');
assert.equal(f({linked_receipt_email:'invalid',saved_receipt_email:'saved@example.test'}),'saved@example.test');
assert.equal(f({}), '');
assert.equal(f(null), '');

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { page } from './dom.mjs';

const globals = { rtpkComments: { step: 2, threads: ['%d thread', '%d threads'], fewer: 'Show fewer replies' } };

function comment(id, folded = false, reply = false) {
	return `<article id="comment-${id}" class="rtpk-c${reply ? ' rtpk-c--reply' : ''}${folded ? ' is-folded' : ''}"><a class="rtpk-c__date" href="#comment-${id}">d</a></article>`;
}

// Threads 1-2 show, 3-5 are folded. Thread 1 has four replies, two folded.
const html = `
<div id="comments" class="rtpk-comments" data-rtpk-comments>
	<ol>
		<li class="rtpk-thread" data-rtpk-thread>${comment(1)}
			<div class="rtpk-thread__replies">${comment(11, false, true)}${comment(12, false, true)}${comment(13, true, true)}${comment(14, true, true)}
				<button type="button" data-rtpk-replies aria-expanded="false" data-label="Show 2 more replies"><span data-rtpk-label>Show 2 more replies</span></button>
			</div>
		</li>
		<li class="rtpk-thread" data-rtpk-thread>${comment(2)}</li>
		<li class="rtpk-thread is-folded" data-rtpk-thread>${comment(3)}</li>
		<li class="rtpk-thread is-folded" data-rtpk-thread>${comment(4)}
			<div class="rtpk-thread__replies">${comment(41, false, true)}${comment(42, false, true)}${comment(43, true, true)}
				<button type="button" data-rtpk-replies aria-expanded="false" data-label="Show 1 more reply"><span data-rtpk-label>Show 1 more reply</span></button>
			</div>
		</li>
		<li class="rtpk-thread is-folded" data-rtpk-thread>${comment(5)}</li>
	</ol>
	<div class="more-wrap"><button type="button" data-rtpk-more>Show more comments <span data-rtpk-more-count>3 threads</span></button></div>
</div>`;

const folded = (doc) => [...doc.querySelectorAll('.is-folded')].map((e) => e.id || e.querySelector('article').id);

test('marks the section so folding applies', () => {
	const { document } = page(html, ['passkeys-comment-list'], { globals });
	assert.ok(document.querySelector('[data-rtpk-comments]').classList.contains('is-js'));
});

test('show more comments unfolds a batch, updates the count and hides when done', () => {
	const { document } = page(html, ['passkeys-comment-list'], { globals });
	const more = document.querySelector('[data-rtpk-more]');
	more.click();
	assert.equal(document.querySelectorAll('[data-rtpk-thread].is-folded').length, 1);
	assert.equal(document.querySelector('[data-rtpk-more-count]').textContent, '1 thread');
	assert.equal(document.activeElement.getAttribute('href'), '#comment-3', 'focus moves to the first new comment');
	more.click();
	assert.equal(document.querySelectorAll('[data-rtpk-thread].is-folded').length, 0);
	assert.equal(more.parentNode.hidden, true);
});

test('show more replies unfolds and folds back a thread', () => {
	const { document } = page(html, ['passkeys-comment-list'], { globals });
	const button = document.querySelector('[data-rtpk-replies]');
	button.click();
	assert.ok(!document.getElementById('comment-13').classList.contains('is-folded'));
	assert.ok(!document.getElementById('comment-14').classList.contains('is-folded'));
	assert.equal(button.getAttribute('aria-expanded'), 'true');
	assert.equal(button.textContent.trim(), 'Show fewer replies');
	button.click();
	assert.ok(document.getElementById('comment-13').classList.contains('is-folded'));
	assert.ok(!document.getElementById('comment-12').classList.contains('is-folded'), 'the first two stay');
	assert.equal(button.textContent.trim(), 'Show 2 more replies');
});

test('a link to a folded reply in a folded thread opens both', () => {
	const { document } = page(html, ['passkeys-comment-list'], { globals, url: 'https://example.test/post/#comment-43' });
	assert.ok(!document.getElementById('comment-43').classList.contains('is-folded'));
	const threads = [...document.querySelectorAll('[data-rtpk-thread]')];
	assert.ok(!threads[2].classList.contains('is-folded'), 'threads before it open too');
	assert.ok(!threads[3].classList.contains('is-folded'));
	assert.ok(threads[4].classList.contains('is-folded'), 'later threads stay folded');
	assert.equal(document.querySelector('[data-rtpk-more-count]').textContent, '1 thread');
});

test('other hashes change nothing', () => {
	const { document } = page(html, ['passkeys-comment-list'], { globals, url: 'https://example.test/post/#respond' });
	assert.equal(folded(document).length, 6, '3 threads and 3 replies');
});

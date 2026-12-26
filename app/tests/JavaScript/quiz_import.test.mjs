import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const source = await readFile(new URL('../../assets/lib/quiz_import.js', import.meta.url), 'utf8');
const { parseImportedQuestions } = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);

test('imports Ukrainian UTF-8/BOM, Windows newlines and multiple correct answers', () => {
    const rows = parseImportedQuestions('\uFEFFСтолиця?;Київ*;Львів\r\n\r\nПарні?;2*;4*;5\r\n');
    assert.equal(rows.length, 2);
    assert.equal(rows[0].text, 'Столиця?');
    assert.equal(rows[0].kind, 'single');
    assert.equal(rows[1].kind, 'multiple');
    assert.deepEqual(rows[1].answers.map(answer => answer.correct), [true, true, false]);
});
test('rejects incomplete imports, blank answers, missing correct answers and too many answers', () => {
    for (const text of ['', 'Title;only one*', 'Question;Yes;No', 'Question;;No*', 'Question;*;No', ';Yes*;No', 'Q;Yes*;No\nInvalid line', `Q;${Array.from({length: 11}, (_, i) => i === 0 ? 'Yes*' : 'No').join(';')}`]) {
        assert.throws(() => parseImportedQuestions(text));
    }
});
test('preserves literal markup as text for form values', () => {
    const rows = parseImportedQuestions('<script>question</script>;Yes*;<img src=x>');
    assert.equal(rows[0].text, '<script>question</script>');
    assert.equal(rows[0].answers[1].text, '<img src=x>');
});

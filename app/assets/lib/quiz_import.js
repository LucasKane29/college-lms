export function parseImportedQuestions(text) {
    const rows = text.replace(/^\uFEFF/, '').split(/\r?\n/).filter(line => line.trim()).map(line => line.split(';').map(part => part.trim()));
    if (!rows.length || rows.some(parts => parts.length < 3 || parts.length > 11 || !parts[0] || parts.some(part => !part.replace(/\*$/, '').trim()) || !parts.slice(1).some(part => part.endsWith('*')))) {
        throw new Error('Формат: Питання; Варіант 1; Варіант 2*. Позначте правильну відповідь зірочкою.');
    }
    return rows.map(([text, ...options]) => ({
        text,
        kind: options.filter(option => option.endsWith('*')).length > 1 ? 'multiple' : 'single',
        answers: options.map(option => ({ text: option.replace(/\*$/, '').trim(), correct: option.endsWith('*') })),
    }));
}

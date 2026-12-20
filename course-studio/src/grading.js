function markQuestion(question, answer, partial) {
  if (question.type === 'essay') return null;
  const normalize = value => value.trim().toLocaleLowerCase();
  const responses = Array.isArray(answer) ? answer : typeof answer === 'string' ? [answer] : [];
  if (!responses.length || responses.every(value => !value.trim())) return 0;
  const actual = [...new Set(responses.map(normalize))];
  const expected = question.answers.map(normalize);
  if (question.type === 'short') return actual.length === 1 && expected.includes(actual[0]) ? question.marks : -question.penalty;
  const correct = actual.filter(value => expected.includes(value)).length;
  if (correct === expected.length && correct === actual.length) return question.marks;
  if (question.type === 'multiple' && partial) return (correct / expected.length) * question.marks - (actual.length - correct) * question.penalty;
  return -question.penalty;
}

export function grade(assessment, answers) {
  return assessment.questions.map(question => ({
    id: question.id, marks: markQuestion(question, answers[question.id], assessment.partialMarks),
    possible: question.marks, feedback: question.type === 'essay' ? '' : question.feedback,
  }));
}
export function totals(result) {
  return {
    possible: result.reduce((total, item) => total + item.possible, 0),
    score: Math.round(result.reduce((total, item) => total + (item.marks ?? 0), 0) * 100) / 100,
    status: result.some(item => item.marks === null) ? 'submitted' : 'graded',
  };
}

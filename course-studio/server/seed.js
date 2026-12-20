import { emptyDraft, makeBlock, makeNode } from '../src/model.js';

export const demoId = 'zimsec-computer-science';
export const demoLessonId = 'binary-introduction';

export function demoCourse() {
  const draft = emptyDraft('ZIMSEC O-Level Computer Science');
  Object.assign(draft.metadata, {
    subtitle: 'Foundations of computing and digital systems',
    subject: 'Computer Science', category: 'Technology', board: 'ZIMSEC', country: 'Zimbabwe', grade: 'O-Level',
    language: 'English', instructor: 'Sarah Moyo', duration: '8 modules', curriculum: 'Provisional demonstration',
    description: 'Explore computing systems, binary, networks, algorithms, programming and databases through practical lessons.',
    outcomes: ['Explain how computers represent and process information.', 'Design algorithms and apply them to practical problems.'],
  });
  const titles = [
    'Computer Systems and Applications', 'Data Representation and Digital Logic',
    'Networks and Internet Technologies', 'Computer Security and Ethics',
    'Systems Analysis and Algorithm Design', 'Computer Programming',
    'Databases and Information Management', 'Web Development and Technopreneurship',
  ];
  const modules = titles.map((title, index) => makeNode('module', title, null, { id: `module-${index + 1}` }));
  draft.nodes.push(...modules);

  function lesson(index, id, title, objectives, blocks, props = {}) {
    const node = makeNode('lesson', title, modules[index - 1].id, { id, objectives, blocks, ...props });
    draft.nodes.push(node);
    return node;
  }
  function text(title, body) { return makeBlock('rich_text', { title, text: body }); }
  function activity(type, content) { return makeBlock(type, content); }
  const objectives = [
    'Explain why computers use the binary number system.',
    'Convert between binary and decimal numbers.',
    'Identify the place value of each bit in an 8-bit number.',
  ];
  lesson(1, 'systems-introduction', 'Introduction to Computer Systems', ['Describe the input–process–output model.'], [
    text('How a computer works', 'A computer takes **input**, processes it using instructions, and produces **output**. Storage lets it retain data for later use.'),
    activity('ordering', { title: 'Order the stages', prompt: 'Arrange the stages of a simple computer system.', items: ['Input', 'Processing', 'Output'] }),
  ]);
  lesson(1, 'systems-hardware', 'Hardware and Software', ['Distinguish hardware from software.'], [
    text('Hardware and software', 'Hardware is the physical equipment. Software is the set of instructions that guides the hardware.'),
    activity('matching', { title: 'Match each example', pairs: [{ left: 'Keyboard', right: 'Hardware' }, { left: 'Spreadsheet application', right: 'Software' }] }),
  ]);
  lesson(2, demoLessonId, 'Introduction to Binary Numbers', objectives, [
    activity('learning_objectives', { items: objectives }),
    text('What is binary?', 'Binary is a **base-2 number system** that uses only two digits: **0** and **1**. While we count in decimal (base 10), computers use binary because electronic circuits can reliably represent two states: on and off.\n\nEach binary digit is called a **bit**. The value of a bit depends on its position in the number.'),
    activity('binary_simulator', { initial: 13 }),
    activity('worked_example', { title: 'Convert 1101 to decimal', prompt: 'Add the place values of the bits that are switched on.', steps: ['Write the four place values: 8, 4, 2 and 1.', 'Add 8 + 4 + 1.', 'The answer is 13 in decimal.'] }),
    activity('flashcards', { cards: [{ front: 'What is a bit?', back: 'A binary digit with a value of 0 or 1.' }, { front: 'What is 101 in decimal?', back: '5, because 4 + 1 = 5.' }] }),
    activity('quiz', { assessmentId: 'binary-quiz' }),
  ], { description: 'Understand how computers represent information using a base-2 number system.' });
  lesson(2, 'binary-conversion', 'Converting Number Systems', ['Convert decimal numbers to binary.'], [
    text('Repeated division', 'Divide by two and record the remainder. Repeat until the quotient is zero, then read the remainders from last to first.'),
    activity('binary_simulator', { initial: 42 }),
  ]);
  lesson(2, 'logic-gates', 'Logic Gates and Truth Tables', ['Interpret the output of a two-input logic gate.'], [
    text('Logic gates', 'A logic gate uses a truth table to specify its output for each combination of inputs.'),
    activity('logic_gate', { gate: 'AND' }),
  ]);
  lesson(3, 'networks-topology', 'Network Topologies', ['Compare star, ring and mesh networks.'], [
    text('Connecting devices', 'A network topology describes how the devices and links in a network are arranged.'),
    activity('topology', { topology: 'Star' }),
  ]);
  lesson(4, 'security-ethics', 'Keeping Information Safe', ['Distinguish confidentiality, integrity and availability.'], [
    text('Protecting information', 'Strong unique passwords and multi-factor authentication reduce account compromise. Encryption and access controls help protect confidential data.'),
    activity('checklist', { title: 'Account safety checklist', items: ['Use a unique passphrase', 'Enable multi-factor authentication', 'Know how to report suspicious messages'] }),
  ]);
  lesson(5, 'algorithm-flow', 'Designing a Flowchart', ['Order the steps in a selection algorithm.'], [
    text('Algorithms and decisions', 'A flowchart represents the steps in an algorithm. A decision node sends the flow along one of several branches.'),
    activity('ordering', { title: 'Flowchart exercise', prompt: 'Arrange a flowchart that checks whether a value passes a threshold.', items: ['Start', 'Read a value', 'Compare value with threshold', 'Display the result', 'End'] }),
  ]);
  lesson(6, 'programming-variables', 'Variables and Output', ['Predict simple pseudocode output.'], [
    text('Tracing instructions', 'A variable stores a value. Read the following pseudocode one line at a time and track how the value changes.'),
    activity('programming', { title: 'Trace the program', prompt: 'Enter the final value printed by the program.', starter: 'SET score TO 4\nSET score TO score + 3\nPRINT score', expectedOutput: '7' }),
  ]);
  lesson(7, 'database-filter', 'Filtering Database Records', ['Identify records that meet a filter condition.'], [
    text('Filter records', 'A filter returns records that meet a condition. This example uses a table of books.'),
    activity('data_filter', { title: 'Database filtering exercise', prompt: 'Select every book with Year at least 2020.', columns: ['Book', 'Year'], rows: [['The Night Sky', '2018'], ['Computing Today', '2021'], ['Garden Notes', '2019'], ['Design Patterns for Schools', '2024']], expected: [1, 3] }),
  ]);
  lesson(8, 'web-project', 'Planning a Web Project', ['Plan a web page that addresses a community need.'], [
    text('Practical project', 'Sketch a landing page for a small school initiative. Include a headline, a short description and a clear call to action.'),
    activity('rubric', { title: 'Project marking rubric', criteria: [
      { criterion: 'Purpose', description: 'Explains the audience and the initiative clearly.', marks: 4 },
      { criterion: 'Structure', description: 'Uses a clear hierarchy and accessible labels.', marks: 4 },
      { criterion: 'Practicality', description: 'Includes a feasible call to action.', marks: 2 },
    ] }),
  ]);
  draft.assessments.push({
    id: 'binary-quiz', title: 'Binary Number Systems Quiz', instructions: 'Choose the best answer for each question.',
    duration: 10, attempts: 5, shuffleQuestions: false, shuffleAnswers: false, partialMarks: true, opensAt: '', closesAt: '',
    questions: [
      { id: 'binary-q1', type: 'single', prompt: 'Which digits are used in the binary number system?', options: ['0 and 1', '1 and 2', '0 through 9', 'A and B'], answers: ['0 and 1'], marks: 1, penalty: 0, feedback: 'Binary is base 2 and uses only 0 and 1.', difficulty: 'Beginner', rubric: '' },
      { id: 'binary-q2', type: 'single', prompt: 'What is the decimal value of binary 101?', options: ['3', '4', '5', '6'], answers: ['5'], marks: 1, penalty: 0, feedback: 'The occupied place values are 4 and 1.', difficulty: 'Beginner', rubric: '' },
    ],
  });
  return draft;
}

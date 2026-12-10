"""Rebuild the M17 schema from reviewed source text; standard-library only."""
from copy import deepcopy
import hashlib
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / 'formulario principal/M17 - Request For Student Visa Information - post 23 March 2024.pdf'


def text(title, visual=None, multiline=False):
    field = {'type': ['string', 'null'], 'title': title,
             'x-ui': 'textarea' if multiline else 'text'}
    if visual is not None:
        field['x-pdf'] = {'estimatedCharacters': visual, 'overflow': 'annex'}
    return field


def boolean(title):
    return {'type': ['boolean', 'null'], 'title': title, 'x-ui': 'yes-no',
            'x-options': [{'value': True, 'label': 'Yes'}, {'value': False, 'label': 'No'}]}


def date(title, month=False):
    field = {'title': title, 'type': ['string', 'null'],
             'x-ui': 'month' if month else 'date',
             'x-pdf': {'format': 'MM/YYYY' if month else 'DD/MM/YYYY'}}
    if month:
        field['pattern'] = r'^\d{4}-(0[1-9]|1[0-2])$'
    else:
        field['format'] = 'date'
    return field


def money(title, visual):
    # Decimal strings preserve cents; a blank field is null, not zero.
    return {'type': ['string', 'null'], 'title': title,
            'pattern': r'^(0|[1-9][0-9]*)(\.[0-9]{1,2})?$', 'x-ui': 'money',
            'x-currency': 'AUD', 'x-pdf': {'estimatedCharacters': visual, 'overflow': 'annex'}}


def choice(title, values):
    return {'title': title, 'type': ['string', 'null'], 'enum': [None, *values], 'x-ui': 'select'}


def obj(properties):
    return {'type': 'object', 'properties': properties, 'additionalProperties': False}


def table(properties, rows):
    return {'type': 'array', 'items': obj(properties), 'x-ui': 'repeatable-table',
            'x-pdf': {'visibleRows': rows, 'overflow': 'annex'},
            'x-emptyAnswerMeaning': 'No applicable records; distinct from an unanswered/missing question.'}


QUESTIONS = {}


def question(number, section, pages, prompt, answer, help_text=None):
    field = deepcopy(answer)
    field.update({'title': prompt, 'x-number': number, 'x-section': section,
                  'x-source': {'printedPages': pages, 'pdfPages': [p + 1 for p in pages]},
                  'x-storage': 'signature_meta' if number == 24 else f'form_data.q{number}',
                  'x-editableBy': ['APPLICANT'] if number == 24 else ['OFFICER', 'APPLICANT'],
                  'x-editableStatus': 'READY_TO_SIGN' if number == 24 else 'IN_PROGRESS',
                  'x-completion': {'includeBeforeSigning': number != 24}})
    if help_text:
        field['x-help'] = help_text
    QUESTIONS[f'q{number}'] = field


question(1, 1, [1], 'Please give details of each review applicant below. If there is more than one review applicant, please give details of the primary applicant first, followed by all other applicants.',
         obj({'art_file_number': text('ART file number:', 30),
              'applicants': table({'name': text('Name', 80), 'date_of_birth': date('Date of birth')}, 4)}), [
             'Note: The primary applicant is the person seeking to satisfy the primary criteria for the visa on the basis of being enrolled in a registered course of study.',
             'Note: If there are more than four review applicants, please attach an additional sheet with details of the remaining applicants.'
         ])
question(2, 2, [2], 'Please give details of all study/courses that you (the primary applicant) undertook BEFORE arriving in Australia (complete or incomplete).',
         table({'institution': text('Educational institution', 45), 'course_name': text('Course name', 45),
                'started': date('Course started (mm/yyyy)', True), 'ended': date('Course ended (mm/yyyy)', True),
                'completion': choice('Complete or not completed', ['Course complete', 'Did not complete'])}, 4))
question(3, 2, [2], 'Please give details of your (the primary applicant’s) work experience BEFORE arriving in Australia (paid and unpaid).',
         table({'employer': text('Employer', 45), 'job_title': text('Job title', 45),
                'started': date('Started (mm/yyyy)', True), 'ended': date('Ended (mm/yyyy)', True),
                'annual_salary': money('Annual Salary ($AUD)', 15)}, 4))
question(4, 2, [2], 'Please give details of your (the primary applicant’s) family in your home country, including spouse, de facto partner, children, parents and siblings.',
         table({'name': text('Name', 45), 'relationship': text('Relationship to primary applicant', 45),
                'country_of_residence': text('Country of residence', 55),
                'last_seen': date('Date the primary applicant last saw this person (mm/yyyy)', True)}, 6))
ASSET_HELP = [
    'Please provide documentary evidence of your ownership of the above property or other significant assets not already provided to the Tribunal or the Department of Home Affairs.',
    'Without supporting documentary evidence, the Tribunal may not be satisfied you own these assets.'
]
question(5, 2, [3], 'Please give details of your (the primary applicant’s) property or other significant assets in your home country.',
         table({'description': text('Description of asset', 90), 'value': money('Value ($AUD)', 15),
                'location': text('Location of asset', 55)}, 4), ASSET_HELP)
question(6, 2, [3], '(a) Are you required to undertake military service in your home country?',
         obj({'a': boolean('(a) Are you required to undertake military service in your home country?'),
              'b': boolean('(b) If you answer YES, have you completed your military service?')}))
question(7, 2, [3], '(a) Is there political or civil unrest in your home country?',
         obj({'a': boolean('(a) Is there political or civil unrest in your home country?'),
              'b': boolean('(b) If you answer YES, is there any reason(s) you cannot return to your home country?'),
              'c': text('(c) If you answer YES, please give details as to the reason(s) you cannot return to your home country?', 1200, True)}))
question(8, 2, [4], 'Is a similar course(s) to your current and proposed study available in your home country or region?',
         boolean('Is a similar course(s) to your current and proposed study available in your home country or region?'))
question(9, 2, [4], 'Please tell us anything you would like the Tribunal to know about your circumstances in your home country (not covered above) and anything you would like the Tribunal to take into account.',
         text('', 3000, True), [
             'When considering the circumstances in your home country, the Tribunal will consider the following factors if they are relevant to your situation.',
             'Your reasons for not undertaking study in your home country, if a similar course is available there.',
             'Your personal ties to your home country (for example, family, community and employment) if not mentioned above and whether these would serve as a significant incentive for you to apply for a Student visa as means of obtaining entry to Australia for purposes other than study.',
             'Your economic circumstances and whether they may present as a significant incentive for you to apply for a Student visa as means of obtaining entry to Australia for purposes other than study.',
             'Any military service commitments and whether they present as a significant incentive for you to apply for a Student visa as means of obtaining entry to Australia for purposes other than study.',
             'Any political and civil unrest in your home country of a nature that would present as a significant incentive for you for you to apply for a Student visa as means of obtaining entry to Australia for purposes other than study.',
             'Any other matter you consider relevant.'
         ])
question(10, 3, [5, 6], 'Please give details of all courses that you (the primary applicant) are currently and have been ENROLLED in while in Australia',
         table({'institution': text('Educational institution', 120), 'course_name': text('Course name', 120),
                'first_enrolled': date('When did you first enrol in this course (mm/yyyy)', True),
                'enrolment_status': choice('Enrolment status (select the most appropriate response)', [
                    'Studying now', 'Future enrolment', 'Course complete', 'Partially complete', 'Did not complete', 'Never started']),
                'started': date('Course start date (mm/yyyy)', True), 'ended': date('Course end date (mm/yyyy)', True)}, 6), [
             'Please include any:', 'current or future enrolments', 'courses successfully completed', 'cancelled enrolments',
             'enrolments not completed, partially completed and never started',
             'For past enrolments, please give your actual dates of study, unless you never started the course in which case you may leave the course start and end dates blank. For future enrolments, please give your proposed dates of study as shown on your Confirmation of Enrolment (CoE).',
             'Please provide documentary evidence from your education provider as to courses completed or partially completed not already provided to the Tribunal or the Department of Home Affairs.',
             'Without supporting documentary evidence, the Tribunal may not be satisfied that you have partially completed or successfully completed the courses.'
         ])
question(11, 3, [6], 'Please give details of all periods (if any) that you (the primary applicant) were not enrolled in a registered course while in Australia as the holder of a Student visa, and any reasons for not being enrolled.',
         table({'from': date('Not enrolled from (mm/yyyy)', True), 'to': date('Not enrolled to (mm/yyyy)', True),
                'reason': text('Reason for not being enrolled', 85)}, 5))
question(12, 3, [6], 'Please give details of your (the primary applicant’s) work experience in Australia (paid and unpaid).',
         table({'employer': text('Employer', 50), 'job_title': text('Job title', 45),
                'started': date('Start date (mm/yyyy)', True), 'ended': date('End date (mm/yyyy)', True),
                'hours_per_fortnight': {'type': ['number', 'null'], 'minimum': 0,
                    'title': 'Average hours worked per fortnight', 'x-pdf': {'estimatedCharacters': 8, 'overflow': 'annex'}},
                'earnings_per_fortnight': money('Amount earned per fortnight (AUD)', 10)}, 5))
question(13, 3, [7], 'Please give details your (the primary applicant’s) family in Australia, including spouse, de facto partner, children, parents and siblings, and whether you are living with this family member.',
         table({'name': text('Name', 75), 'relationship': text('Relationship to primary applicant', 60),
                'immigration_status': choice('Immigration status of the family member', [
                    'Australian citizen', 'Australian permanent resident', 'Holds an Australian temporary visa']),
                'living_together': boolean('Living together')}, 6))
question(14, 3, [8], 'Please tell us anything you (the primary applicant) would like the Tribunal to know about your circumstances in Australia and anything you would like the Tribunal to take into account.',
         text('', 4000, True), [
             'When considering the circumstances in Australia, the Tribunal will consider the following factors if they are relevant to your situation.',
             'Your knowledge of living in Australia.',
             'Your knowledge of your current and proposed course(s) of study and associated education provider including your previous study and qualifications',
             'The level of research you have undertaken into your proposed course(s) of study and living arrangements.',
             'Whether the Student visa is being used to maintain ongoing residence and not for the purpose of study.',
             'Any other matter you consider relevant.'
         ])
question(15, 4, [9], 'Please tell us anything you (the primary applicant) would like the Tribunal to know about why your current and any proposed course(s) (if any) are valuable to your future and anything you would like the Tribunal to take into account.',
         text('', 3500, True), [
             'When considering the value of your current and proposed course(s) to your future, the Tribunal will consider the following factors if they are relevant to your situation.',
             'How the course(s) you are undertaking and proposing to undertake is consistent with your current level of education;',
             'How the course(s) you are undertaking and proposing to undertake is consistent with your past employment;',
             'How the course(s) will assist you to obtain employment or improve your employment prospects when you return to your home country or another country;',
             'Your reasons for any changes to career and/or study pathway;',
             'The remuneration you could expect to receive in your home country or another country, using the qualifications to be gained from your study in Australia; and',
             'Any other matter you consider relevant.'
         ])
question(16, 5, [10], 'What date did you (the primary applicant) first arrive in Australia?', date('First arrival'))
question(17, 5, [10], 'Please give details of all Australian visas you (the primary applicant) hold or have held previously.',
         table({'visa_type': text('Visa type', 90), 'application_date': date('Application date (mm/yyyy)', True),
                'granted': date('Date visa granted (mm/yyyy)', True), 'ceased': date('Date visa ceased (mm/yyyy)', True),
                'family_unit_member': boolean('Did you hold this visa as a member of the family unit of the primary visa holder?')}, 4))
question(18, 5, [10], 'Please reply Yes or No to the following questions:', obj({
    'pending_application': boolean('Have you (the primary applicant) applied for any other Australian visa where a decision on that application has not yet been made?'),
    'visa_refused': boolean('Other than the current Student visa application, have you (the primary applicant) ever been refused a visa to any country (including Australia)?'),
    'visa_cancelled': boolean('Have you (the primary applicant) ever held a visa to any country (including Australia) that was cancelled or considered for cancellation?'),
    'other_country_noncompliance': boolean('If you have travelled to countries other than Australia, have you failed to comply with the migration laws of that country?'),
    'australian_visa_noncompliance': boolean('Have you (the primary applicant) failed to comply with the conditions of all current and previously held Australian visas?')
}))
question(19, 5, [11], 'If you answered YES to any of the questions at Question 18, please give details including:',
         text('', 1000, True), ['the country', 'the type of visa', 'the date of application',
             '(if applicable) the date and reason the visa was refused, cancelled or considered for cancellation',
             'Any other relevant information, explanation or circumstances (including circumstances beyond your control)'])
question(20, 5, [11], 'Do you have health insurance for the duration of your stay in Australia?', boolean('Health insurance'))
question(21, 6, [12], 'Please tell us about any other relevant matter you would like the Tribunal to take into account.',
         text('', 3600, True), [
             'When considering any other relevant matter, the Tribunal will consider the following factors if they are relevant to your situation.',
             'If you have multiple course loads, whether successful completion of the course(s) you are studying would be impossible or highly improbable',
             'If you previously held a Student visa – whether you were reasonably engaged in the course of study for which the visa was granted having regard to whether:',
             {'items': ['you satisfied course requirements;', 'you participated in assessment activities;',
                        'you commenced and completed your course as scheduled;', 'you demonstrated logical course progression;',
                        'you have a history of starting, but not completing courses; and',
                        'there are study gaps of concern, a pattern of changing or deferring courses, changing to unrelated courses or changing education providers.']}
         ])
question(22, 6, [13], 'Please give details of your (the primary applicant’s) property or other significant assets you own in Australia',
         table({'description': text('Description of asset', 160), 'value': money('Value ($AUD)', 10)}, 6), ASSET_HELP)
question(23, 7, [13], 'Please tell us anything else you wish the Tribunal to consider.', text('', 2500, True))
question(24, 8, [14], 'I, as the primary applicant, declare that the information provided in this form is complete and correct.\nIf there is more than one review applicant, I am authorised to sign on behalf of all applicants.', obj({
    'accepted': {'type': 'boolean', 'const': True, 'title': 'Declaration accepted'},
    'name': text('Name', 70),
    'signature_png_base64': {'type': 'string', 'contentEncoding': 'base64', 'contentMediaType': 'image/png',
                             'x-ui': 'signature-canvas', 'x-pdf': {'widthMm': 126, 'heightMm': 13, 'fit': 'contain'}},
    'signed_at': {'type': 'string', 'format': 'date-time', 'x-serverGenerated': True,
                  'x-pdf': {'format': 'DD/MM/YYYY'}},
    'actor_id': {'type': 'string', 'x-serverGenerated': True},
    'ip': {'type': 'string', 'x-serverGenerated': True},
    'user_agent': {'type': 'string', 'x-serverGenerated': True}
}))

# Conditions are declarative UI/completion metadata, implemented in backend Step 3.
CONDITIONS = [
    ('q6.b', {'path': 'q6.a', 'equals': True}),
    ('q7.b', {'path': 'q7.a', 'equals': True}),
    ('q7.c', {'all': [{'path': 'q7.a', 'equals': True}, {'path': 'q7.b', 'equals': True}]}),
    ('q19', {'any': [{'path': f'q18.{key}', 'equals': True} for key in QUESTIONS['q18']['properties']]})
]
for target, condition in CONDITIONS:
    pieces = target.split('.')
    node = QUESTIONS[pieces[0]]
    if len(pieces) > 1:
        node = node['properties'][pieces[1]]
    node['x-activeWhen'] = condition

QUESTIONS['q10']['items']['properties']['started']['x-optionalWhen'] = {'path': 'enrolment_status', 'equals': 'Never started', 'scope': 'row'}
QUESTIONS['q10']['items']['properties']['ended']['x-optionalWhen'] = {'path': 'enrolment_status', 'equals': 'Never started', 'scope': 'row'}
QUESTIONS['q10']['x-pdf']['rowsPerPage'] = [4, 2]
QUESTIONS['q24']['required'] = list(QUESTIONS['q24']['properties'])
QUESTIONS['q24']['properties']['name']['type'] = 'string'
QUESTIONS['q24']['properties']['name']['minLength'] = 1
QUESTIONS['q24']['properties']['signature_png_base64']['minLength'] = 1

SCHEMA = {
    '$schema': 'https://json-schema.org/draft/2020-12/schema',
    'title': 'M17 — Request for Student visa information – Genuine Student form',
    'description': 'Typed draft/snapshot schema. Questions may be absent while saving a draft. x-* annotations are application metadata, not JSON Schema validation keywords.',
    'type': 'object', 'additionalProperties': False, 'properties': QUESTIONS,
    'x-version': '1.0.0',
    'x-source': {'path': str(SOURCE.relative_to(ROOT)).replace('\\', '/'),
                 'sha256': hashlib.sha256(SOURCE.read_bytes()).hexdigest(), 'pageCount': 15,
                 'language': 'en', 'applicabilityAsPrinted': 'This form is for visa applications made on or after 23 March 2024.'},
    'x-instructions': [
        'If there is more than one review applicant, you must have the authority of each applicant to provide the information in this form on their behalf.',
        'Except where otherwise indicated, the questions in this form relate to the primary applicant. The primary applicant is the person seeking to satisfy the primary criteria for a Student visa on the basis of being enrolled in a registered course of study.',
        'If there is not enough space to respond to any question in this form, please attach additional sheets with your response.',
        'You may also provide any additional information, including any documents, you wish to give in support of your application when you return this form.',
        'Information in a language other than English must be accompanied by an English translation from an accredited translator.',
        'In considering whether an applicant is a genuine applicant for entry and stay as a student, the ART must have regard to Ministerial Direction No. 106. ‘Assessing the genuine entry and stay requirements for student visa and student guardian visa applications.’'
    ],
    'x-sections': [{'id': i + 1, 'title': title} for i, title in enumerate([
        'Review applicant information', 'Circumstances in your home country', 'Your circumstances in Australia',
        'Value of your current and proposed study to your future', 'Your immigration history',
        'Any other relevant matter', 'Additional Information', 'Declaration'])],
    'x-pdf': {'fontSizePt': 10, 'lineHeightPt': 12, 'estimatedPaddingPt': 1.5,
              'estimatesAreNotInputLimits': True, 'overflowDecision': 'Measure rendered text with final TCPDF font and cell dimensions.',
              'annexReference': 'Ver Anexo - Pregunta #[N]', 'annexHeading': 'ANEXO DE CONTINUACIÓN - FORMULARIO M17',
              'preserveFullAnswer': True},
    'x-storage': {'editableQuestions': [f'q{i}' for i in range(1, 24)],
                  'signatureQuestion': 'q24', 'signatureColumn': 'signature_meta',
                  'note': 'Reject q24 on PATCH. Compose q24 from signature_meta for a final read/PDF snapshot; signing must not mutate frozen form_data.'},
    'x-completion': {'exclude': ['q24'], 'evaluateOnlyActiveFields': True,
                     'falseIsAnswered': True, 'zeroIsAnswered': True,
                     'nullIsUnanswered': True, 'emptyStringIsUnanswered': True,
                     'emptyArrayIsExplicitNoRecords': True,
                     'primaryApplicantRequired': True,
                     'note': 'Backend must validate applicable field completeness and semantic dates before READY_TO_SIGN. Draft validation alone does not authorize signing.'}
}

if __name__ == '__main__':
    output = ROOT / 'app/schema/m17.schema.json'
    output.parent.mkdir(parents=True, exist_ok=True)
    output.write_text(json.dumps(SCHEMA, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    print(f'Generated {output.relative_to(ROOT)}: {len(QUESTIONS)} questions.')

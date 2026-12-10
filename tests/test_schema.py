"""Validate the schema and important source/draft/annex contracts."""
import hashlib
import importlib.util
import json
import unittest
from pathlib import Path

from jsonschema import Draft202012Validator, FormatChecker

ROOT = Path(__file__).resolve().parents[1]
SCHEMA = json.loads((ROOT / 'app/schema/m17.schema.json').read_text(encoding='utf-8'))
VALIDATOR = Draft202012Validator(SCHEMA, format_checker=FormatChecker())


class SchemaTests(unittest.TestCase):
    def test_meta_schema(self):
        Draft202012Validator.check_schema(SCHEMA)

    def test_exact_24_questions_and_8_sections(self):
        self.assertEqual(list(SCHEMA['properties']), [f'q{i}' for i in range(1, 25)])
        self.assertEqual(len(SCHEMA['x-sections']), 8)

    def test_source_checksum(self):
        source = ROOT / SCHEMA['x-source']['path']
        self.assertEqual(hashlib.sha256(source.read_bytes()).hexdigest(), SCHEMA['x-source']['sha256'])

    def test_generator_reproduces_artifact(self):
        spec = importlib.util.spec_from_file_location('generator', ROOT / 'tools/generate_schema.py')
        module = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(module)
        self.assertEqual(module.SCHEMA, SCHEMA)

    def test_partial_draft_and_false_zero_answers(self):
        VALIDATOR.validate({})
        VALIDATOR.validate({'q6': {'a': False}, 'q8': False, 'q12': [{'hours_per_fortnight': 0, 'earnings_per_fortnight': '0.00'}]})

    def test_annex_text_and_additional_rows_are_not_truncated(self):
        VALIDATOR.validate({'q19': 'A' * 10000, 'q23': 'á\n' * 5000,
                            'q2': [{'institution': 'Institution ' * 100}] * 12})

    def test_dates_and_currency_formats(self):
        VALIDATOR.validate({'q16': '2024-02-29', 'q3': [{'started': '2024-03', 'annual_salary': '1234.50'}]})
        for data in [{'q16': '2023-02-29'}, {'q3': [{'started': '2024-13'}]},
                     {'q3': [{'annual_salary': -1}]}, {'q3': [{'annual_salary': '1,000.00'}]}]:
            self.assertFalse(VALIDATOR.is_valid(data), data)

    def test_unknown_fields_and_invalid_enum_rejected(self):
        for data in [{'q25': 'extra'}, {'q8': 'yes'}, {'q13': [{'immigration_status': 'Invented'}]},
                     {'q1': {'applicants': [{'unexpected': 'value'}]}}]:
            self.assertFalse(VALIDATOR.is_valid(data), data)

    def test_conditional_metadata_and_enrolment_statuses(self):
        questions = SCHEMA['properties']
        self.assertEqual(len(questions['q18']['properties']), 5)
        self.assertEqual(len(questions['q19']['x-activeWhen']['any']), 5)
        self.assertEqual(questions['q7']['properties']['c']['x-activeWhen']['all'][1]['path'], 'q7.b')
        statuses = questions['q10']['items']['properties']['enrolment_status']['enum']
        self.assertEqual(len(statuses), 7)  # Six original choices plus null for draft.
        self.assertIn('Never started', statuses)
        self.assertNotIn('Cancelled', statuses)

    def test_signature_separate_from_editable_answers(self):
        self.assertNotIn('q24', SCHEMA['x-storage']['editableQuestions'])
        self.assertEqual(SCHEMA['properties']['q24']['x-storage'], 'signature_meta')
        self.assertFalse(VALIDATOR.is_valid({'q24': {'accepted': False}}))


if __name__ == '__main__':
    unittest.main(verbosity=2)

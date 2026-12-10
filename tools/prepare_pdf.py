"""Prepare immutable source PDF and coordinate map. Local build only; needs pypdf."""
import hashlib
import json
from pathlib import Path
import shutil

from pypdf import PdfReader, PdfWriter

ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / 'formulario principal/M17 - Request For Student Visa Information - post 23 March 2024.pdf'
reader = PdfReader(SOURCE)
schema = json.loads((ROOT / 'app/schema/m17.schema.json').read_text(encoding='utf-8'))
cells = []


def add(page, q, path, x, bottom, w, h, kind='text', value=None):
    cell = {'page': page, 'question': q, 'path': path,
            'rect': [round(x, 2), round(float(reader.pages[page-1].mediabox.height)-bottom-h, 2), round(w, 2), round(h, 2)], 'type': kind}
    if value is not None:
        cell['value'] = value
    cells.append(cell)


def grid(page, q, bottoms, h, columns, offset=0):
    for i, bottom in enumerate(bottoms):
        for key, x, w, kind in columns:
            add(page, q, f'q{q}.{i+offset}.{key}', x, bottom, w, h, kind)


def checkboxes(page, q, path, name, value=None):
    for ref in reader.pages[page-1].get('/Annots', []):
        annot = ref.get_object()
        lineage = [annot]
        while lineage[-1].get('/Parent'):
            lineage.append(lineage[-1]['/Parent'].get_object())
        full_name = '.'.join(str(a['/T']) for a in reversed(lineage) if '/T' in a)
        typ = next((a['/FT'] for a in lineage if '/FT' in a), None)
        if full_name != name or typ != '/Btn':
            continue
        states = list(annot.get('/AP', {}).get('/N', {}).keys())
        chosen = value
        if value is None:
            if '/Yes' in states: chosen = True
            elif '/No' in states: chosen = False
            else: continue
        x0,y0,x1,y1 = [float(v) for v in annot['/Rect']]
        add(page, q, path, min(x0,x1), min(y0,y1), abs(x1-x0), abs(y1-y0), 'check', chosen)


add(2,1,'q1.art_file_number',136.9,597.4,154.2,18.6)
for i in range(4):
    add(2,1,f'q1.applicants.{i}.name',136.9,539.9-116.84*i,403.7,18.6)
    for part,x in [('day',136.4),('month',175.5),('year',214.7)]:
        add(2,1,f'q1.applicants.{i}.date_of_birth',x,496.4-116.9*i,32.7,19,'date-'+part)
grid(3,2,[669.7-36.3*i for i in range(4)],34.4,[('institution',59.6,123,'text'),('course_name',185,119,'text'),('started',305.5,76,'month'),('ended',382.7,76,'month')])
for i in range(4):
    for label in ['Course complete','Did not complete']:
        checkboxes(3,2,f'q2.{i}.completion',label+('' if i==0 else f'_{i+1}'),label)
grid(3,3,[435.4-28.9*i for i in range(4)],27.5,[('employer',58.5,125,'text'),('job_title',184.5,119,'text'),('started',305.5,76,'month'),('ended',383,75,'month'),('annual_salary',470,85,'text')])
grid(3,4,[217.8-28.9*i for i in range(6)],28,[('name',59.5,124,'text'),('relationship',184.4,120,'text'),('country_of_residence',305,154,'text'),('last_seen',459.5,95,'month')])
grid(4,5,[706.5-29.1*i for i in range(4)],27.5,[('description',58.9,241,'text'),('value',312.9,86.7,'text'),('location',400.9,154,'text')])
checkboxes(4,6,'q6.a','6ay'); checkboxes(4,6,'q6.b','6by')
checkboxes(4,7,'q7.a','7ay'); checkboxes(4,7,'q7.b','7b')
add(4,7,'q7.c',61,66.4,493.2,179.6)
checkboxes(5,8,'q8','8a'); add(5,9,'q9',61,66,493.2,395)
columns=[('institution',59,94,'text'),('course_name',154.6,94,'text'),('first_enrolled',249.7,76,'month'),('started',426,60,'month'),('ended',489,62,'month')]
grid(6,10,[390-95*i for i in range(4)],93,columns)
grid(7,10,[655.4,560.4],93,columns,4)
statuses=schema['properties']['q10']['items']['properties']['enrolment_status']['enum'][1:]
for i in range(6):
    page=6 if i<4 else 7
    top=469-95*i if i<4 else 734.4-95*(i-4)
    for j,status in enumerate(statuses):
        add(page,10,f'q10.{i}.enrolment_status',331.6,top-14.52*j,9.7,9.4,'check',status)
grid(7,11,[418.3-29.2*i for i in range(5)],28,[('from',60.2,132,'month'),('to',193.3,132,'month'),('reason',326.4,229.5,'text')])
grid(7,12,[176.1-28.9*i for i in range(5)],27.2,[('employer',60,131,'text'),('job_title',193.3,118,'text'),('started',312.7,52.9,'month'),('ended',366.1,52.5,'month'),('hours_per_fortnight',420.3,66.8,'text'),('earnings_per_fortnight',497.9,57,'text')])
grid(8,13,[686.5-46.8*i for i in range(6)],44,[('name',59.7,132.5,'text'),('relationship',192.2,113.1,'text')])
for i in range(6):
    checkboxes(8,13,f'q13.{i}.living_together','13y'+('' if i==0 else str(i)))
    for j,label in enumerate(schema['properties']['q13']['items']['properties']['immigration_status']['enum'][1:]):
        name=label+('' if i==0 else f'_{i+1}')
        if i==5 and j==2: name='undefined_18'
        checkboxes(8,13,f'q13.{i}.immigration_status',name,label)
add(9,14,'q14',58.1,71.6,493.2,528.2)
add(10,15,'q15',61,68.9,493.2,454.6)
for part,x in [('day',60.7),('month',97.4),('year',134.1)]:
    add(11,16,'q16',x,714.3,35.6,18.9,'date-'+part)
grid(11,17,[572.4-37.7*i for i in range(4)],36.2,[('visa_type',59.7,180.1,'text'),('application_date',241.4,70,'month'),('granted',313.1,69,'month'),('ceased',383.8,69,'month')])
for i in range(4): checkboxes(11,17,f'q17.{i}.family_unit_member','17a'+('' if i==0 else str(i)))
for i,key in enumerate(schema['properties']['q18']['properties']): checkboxes(11,18,'q18.'+key,'18a'+str(i+1))
add(12,19,'q19',61,535.6,493.2,139.9); checkboxes(12,20,'q20','20y')
add(13,21,'q21',61,63.7,493.2,471.6)
grid(14,22,[703.7-28.8*i for i in range(6)],27.5,[('description',59.3,427.2,'text'),('value',497.9,57,'text')])
add(14,23,'q23',61,82,493.2,320.2)
add(15,24,'q24.name',174.2,698.6,358.3,18.6)
add(15,24,'q24.signature_png_base64',173.7,650.8,358.6,38.1,'signature')
for part,x in [('day',173.2),('month',212.1),('year',247)]:
    add(15,24,'q24.signed_at',x,606.8,32.1,18.8,'date-'+part)

layout={'sourceSha256':hashlib.sha256(SOURCE.read_bytes()).hexdigest(),'units':'pt','origin':'top-left','cells':cells,
        'tableRows':{'q1.applicants':4,'q2':4,'q3':4,'q4':6,'q5':4,'q10':6,'q11':5,'q12':5,'q13':6,'q17':4,'q22':6}}
assert set(c['question'] for c in cells)==set(range(1,25))
(ROOT/'app/schema/m17.layout.json').write_text(json.dumps(layout,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
(ROOT/'app/resources').mkdir(exist_ok=True)
shutil.copyfile(SOURCE,ROOT/'app/resources/m17-original.pdf')
# Free FPDI parser expects a classic cross-reference table. Rewrite the PDF
# container locally (no rasterization, no visual edits, no Python on the VPS).
template=ROOT/'app/resources/m17-template.pdf'
writer=PdfWriter(clone_from=reader)
writer.write(template)
layout['templateSha256']=hashlib.sha256(template.read_bytes()).hexdigest()
(ROOT/'app/schema/m17.layout.json').write_text(json.dumps(layout,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
print(f'Prepared {len(cells)} cells and original 15-page PDF.')

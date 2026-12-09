# Standalone SQLite predicate tests, not a WordPress/MySQL integration test.
import sqlite3, re
from pathlib import Path
source = Path(__file__).resolve().parents[1] / 'touchstone-infotech-contact-cta-auditor/includes/class-tslg-jobs.php'
queries = re.findall(r'\$wpdb->prepare\( "(SELECT (?:\*|COUNT\(\*\)) FROM %i WHERE run_id=%d AND \(%d=1 OR .*?)",', source.read_text())
assert len(queries) == 2
conn = sqlite3.connect(':memory:')
conn.execute('create table pages(run_id int,post_id int,critical_count int,warning_count int,info_count int)')
conn.executemany('insert into pages values(?,?,?,?,?)', [(1,1,0,0,0),(1,2,1,0,1),(1,3,0,1,0),(1,4,0,0,1),(1,5,1,1,0),(2,6,1,1,1)])
flags = {'all':((1,0,0,0),[1,2,3,4,5]),'issues':((0,1,1,1),[2,3,4,5]),'critical':((0,1,0,0),[2,5]),'warning':((0,0,1,0),[3,5]),'actionable':((0,1,1,0),[2,3,5])}
q1, q2 = [q.replace('%i','pages').replace('%d','?') for q in queries]
for name, (f, expected) in flags.items():
    assert [r[1] for r in conn.execute(q1,(1,*f,100,0))] == expected
    assert conn.execute(q2,(1,*f)).fetchone()[0] == len(expected)
    assert [r[1] for r in conn.execute(q1,(1,*f,1,1))] == expected[1:2]
    print('PASS SQL result, count and pagination:',name)

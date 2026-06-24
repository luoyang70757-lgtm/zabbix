#!/usr/bin/env python3
"""
Filter Zabbix pg_dump plain SQL output to exclude history/trends table data and DDL.
Tables excluded: history, history_bin, history_log, history_str, history_text,
                 history_uint, trends, trends_uint
"""
import sys
import re

SKIP_TABLES = frozenset({
    'history', 'history_bin', 'history_log', 'history_str',
    'history_text', 'history_uint', 'trends', 'trends_uint',
})

in_copy = False
line_count = 0
skip_count = 0

for line in sys.stdin:
    line_count += 1
    if in_copy:
        # End of COPY block marked by \. at start of line
        if line.startswith(r'\.'):
            in_copy = False
        continue

    ls = line.strip()

    # --- COPY data blocks ---
    if ls.startswith('COPY '):
        m = re.search(r'^COPY\s+(?:\w+\.)?(\w+)', ls)
        if m and m.group(1) in SKIP_TABLES:
            in_copy = True
            skip_count += 1
            continue

    # --- DDL statements ---
    # CREATE TABLE
    if ls.startswith('CREATE TABLE '):
        m = re.search(r'CREATE\s+TABLE\s+(?:\w+\.)?(\w+)', ls)
        if m and m.group(1) in SKIP_TABLES:
            skip_count += 1
            continue

    # ALTER TABLE [ONLY] ...
    if ls.startswith('ALTER TABLE ') or ls.startswith('ALTER TABLE ONLY '):
        m = re.search(r'ALTER\s+TABLE\s+(?:ONLY\s+)?(?:\w+\.)?(\w+)', ls)
        if m and m.group(1) in SKIP_TABLES:
            skip_count += 1
            continue

    # CREATE INDEX / CREATE UNIQUE INDEX
    if ls.startswith('CREATE INDEX ') or ls.startswith('CREATE UNIQUE INDEX '):
        m = re.search(r'\bON\s+(?:\w+\.)?(\w+)', ls)
        if m and m.group(1) in SKIP_TABLES:
            skip_count += 1
            continue

    # CREATE SEQUENCE / ALTER SEQUENCE
    if ls.startswith('CREATE SEQUENCE ') or ls.startswith('ALTER SEQUENCE '):
        m = re.search(r'(?:CREATE|ALTER)\s+SEQUENCE\s+(?:\w+\.)?(\w+)', ls)
        if m and m.group(1) in SKIP_TABLES:
            skip_count += 1
            continue

    # pg_catalog.setval for sequences
    if 'pg_catalog.setval' in ls:
        m = re.search(r"setval\s*\(\s*'(?:\w+\.)?(\w+)", ls)
        if m and m.group(1) in SKIP_TABLES:
            skip_count += 1
            continue

    # COMMENT ON [TABLE|COLUMN]
    if ls.startswith('COMMENT ON '):
        m = re.search(r'COMMENT\s+ON\s+(?:TABLE|COLUMN)\s+(?:\w+\.)?(\w+)', ls)
        if m and m.group(1) in SKIP_TABLES:
            skip_count += 1
            continue

    sys.stdout.write(line)

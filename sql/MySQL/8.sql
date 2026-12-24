-- SPDX-License-Identifier: MIT
-- Copyright 2017 J. King, Dustin Wilson et al.
-- See LICENSE and AUTHORS files for details

-- Please consult the SQLite 3 schemata for commented version

alter table arsse_enclosures add column id bigint;
alter table arsse_enclosures add column title longtext;
alter table arsse_enclosures add column preferred boolean not null default 0;
alter table arsse_enclosures add column size bigint;
alter table arsse_enclosures add column duration bigint;

update arsse_enclosures set id = article;
alter table arsse_enclosures change column id id serial;
alter table arsse_enclosures add constraint unique(article,url(255));
alter table arsse_enclosures add constraint primary key(id);

update arsse_meta set value = '9' where "key" = 'schema_version';

-- SPDX-License-Identifier: MIT
-- Copyright 2017 J. King, Dustin Wilson et al.
-- See LICENSE and AUTHORS files for details

-- Please consult the SQLite 3 schemata for commented version

alter table arsse_enclosures add column id bigserial;
alter table arsse_enclosures add column title text;
alter table arsse_enclosures add column preferred smallint not null default 0;
alter table arsse_enclosures add column size bigint;
alter table arsse_enclosures add column duration bigint;
update arsse_enclosures set id = article;
select setval('arsse_enclosures_id_seq', (select max(id) from arsse_enclosures));
alter table arsse_enclosures add constraint arsse_enclosures_article_url_key unique(article,url);
alter table arsse_enclosures add constraint arsse_enclosures_pkey primary key(id);

update arsse_meta set value = '9' where "key" = 'schema_version';

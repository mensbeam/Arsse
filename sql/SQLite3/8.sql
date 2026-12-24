-- SPDX-License-Identifier: MIT
-- Copyright 2017 J. King, Dustin Wilson et al.
-- See LICENSE and AUTHORS files for details

-- Add the id, preferred, size, and duration columns to enclosures
create table arsse_enclosures_new(
    id integer primary key,
    article integer not null references arsse_articles(id) on delete cascade,
    url text not null,
    type text,
    title text,
    preferred integer not null default 0,
    size integer,
    duration integer,
    unique(article,url)
);
insert into arsse_enclosures_new(id,article,url,type) select article,article,url,type from arsse_enclosures;
drop table arsse_enclosures;
alter table arsse_enclosures_new rename to arsse_enclosures;

-- set version marker
pragma user_version = 9;
update arsse_meta set value = '9' where "key" = 'schema_version';

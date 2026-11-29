#!/bin/bash
# usage: checksum.sh <root.cnf windows path> <outfile>  (read-only: CHECKSUM TABLE EXTENDED semua DB non-sistem)
B=/c/laragon/bin/mysql/mysql-8.4.3-winx64/bin; R="$1"
q() { "$B/mysql.exe" --defaults-file="$R" -N -e "$1" | tr -d '\r'; }
for db in $(q "select schema_name from information_schema.schemata where schema_name not in ('mysql','sys','information_schema','performance_schema') order by 1"); do
  tabs=$(q "set session group_concat_max_len=100000; select group_concat(concat('\`',table_schema,'\`.\`',table_name,'\`') order by table_name) from information_schema.tables where table_schema='$db' and table_type='BASE TABLE'")
  [ "$tabs" = "NULL" ] && { echo "$db (tanpa tabel)"; continue; }
  q "CHECKSUM TABLE $tabs EXTENDED"
done > "$2"

SELECT t.term_id,tt.taxonomy,t.slug,REPLACE(t.name,CHAR(9),' '),tt.parent,tt.count,MD5(tt.description) FROM wp_terms t JOIN wp_term_taxonomy tt USING(term_id) ORDER BY tt.taxonomy,t.slug;

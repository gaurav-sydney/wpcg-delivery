SET SESSION group_concat_max_len=67108864;
SELECT tr.object_id, GROUP_CONCAT(CONCAT(tt.taxonomy,':',t.slug) ORDER BY tt.taxonomy,t.slug) FROM wp_term_relationships tr JOIN wp_term_taxonomy tt USING(term_taxonomy_id) JOIN wp_terms t USING(term_id) GROUP BY tr.object_id;

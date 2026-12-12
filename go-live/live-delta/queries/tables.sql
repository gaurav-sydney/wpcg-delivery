SELECT table_name, table_rows, update_time FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY table_name;

-- Create postgres superuser if missing
CREATE ROLE postgres WITH SUPERUSER CREATEDB CREATEROLE INHERIT LOGIN;
ALTER USER postgres WITH ENCRYPTED PASSWORD '';

-- Ensure simutu user has correct password
CREATE ROLE simutu WITH CREATEDB INHERIT LOGIN;
ALTER USER simutu WITH ENCRYPTED PASSWORD 'rsprimamedika';
GRANT ALL PRIVILEGES ON DATABASE simutu TO simutu;

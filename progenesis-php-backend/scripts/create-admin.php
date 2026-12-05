<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../app/bootstrap.php';
echo "Administrator username: "; $user=name_value(trim(fgets(STDIN)));
echo "Password (input may be visible; minimum 12 characters): "; $pass=rtrim(fgets(STDIN),"\r\n");
if (strlen($pass)<12 || strlen($pass)>72) { fwrite(STDERR,"Use 12–72 bytes.\n"); exit(1); }
try { db()->prepare('INSERT INTO admins(username,password_hash) VALUES(?,?)')->execute([$user,password_hash($pass,PASSWORD_DEFAULT)]); echo "Admin created.\n"; }
catch(PDOException $e) { fwrite(STDERR,"Could not create admin. Check DB setup or duplicate username.\n"); exit(1); }

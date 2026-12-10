<?php

return [
    // Thư mục lưu bản sao lưu (mặc định storage/app/backups). Nên trỏ ra ổ/đám mây khác máy chủ DB.
    'path' => env('BACKUP_PATH'),
    // Đường dẫn mysqldump (Windows/Laragon: C:\laragon\bin\mysql\mysql-8.x\bin\mysqldump.exe).
    'mysqldump' => env('BACKUP_MYSQLDUMP', 'mysqldump'),
    // Đường dẫn mysql client cho db:restore (Windows/Laragon: C:\laragon\bin\mysql\mysql-8.x\bin\mysql.exe).
    'mysql' => env('BACKUP_MYSQL', 'mysql'),
];

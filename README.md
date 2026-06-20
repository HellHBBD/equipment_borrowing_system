# 設備借用與維護管理平台

## 1. 專案簡介

本系統為「設備借用與維護管理平台」，用於管理設備借用申請、借用紀錄、歸還檢查、故障回報與維修紀錄。

系統包含三種使用者身分：

- 非會員：可查詢設備清單與設備狀態
- 會員：可登入後提出借用申請、查看申請狀態、查看個人借用紀錄、回報設備異常
- 管理者：可維護設備資料、審核借用申請、辦理歸還、登錄維修紀錄、查看統計查詢

## 2. MySQL 資料庫匯入方式

### 方法一：使用 phpMyAdmin 匯入

1. 啟動 XAMPP。
2. 開啟 Apache。
3. 開啟 MySQL。
4. 瀏覽器進入：

```text
http://localhost/phpmyadmin
```

5. 點選上方「匯入」。
6. 選擇 SQL 檔案：

```text
database/schema_and_data.sql
```

7. 按下「執行」。

此 SQL 檔會自動建立資料庫：

```text
equipment_borrowing_system
```

並建立所有資料表與測試資料。

注意：`schema_and_data.sql` 會刪除並重建 `equipment_borrowing_system` 資料庫，請勿在有重要資料的資料庫上直接匯入。

## 3. PHP 網站執行方式

將本資料夾放到 XAMPP 的 `htdocs` 目錄下，建議資料夾命名為 `equipment_borrowing_system`，例如：

```text
C:\xampp\htdocs\equipment_borrowing_system\
```

確認網站主程式位於：

```text
C:\xampp\htdocs\equipment_borrowing_system\index.php
```

開啟瀏覽器進入：

```text
http://localhost/equipment_borrowing_system/
```

如果資料夾名稱不是 `equipment_borrowing_system`，網址請改成實際資料夾名稱，例如 `http://localhost/main/`。

如果資料庫連線資訊不同，請修改：

```text
config/db.php
```

預設設定：

```text
host = localhost
database = equipment_borrowing_system
username = root
password = ""
charset = utf8mb4
```

可用以下頁面確認資料庫連線與資料表是否正常：

```text
http://localhost/equipment_borrowing_system/db_test.php
```

注意：`db_test.php` 內也有資料庫連線設定；若修改 `config/db.php` 的帳號密碼，也請同步修改 `db_test.php`。

## 4. 測試帳號

會員帳號：

```text
member1 / 1234
member2 / 1234
member3 / 1234
```

管理者帳號：

```text
manager1 / 1234
manager2 / 1234
manager3 / 1234
```

## 5. Access 檔案使用方式

Access 檔案需隨壓縮檔一起提供；目前 PHP 專案本身不會自動產生 `.accdb`。建議 Access 檔案位置：

```text
access/equipment_borrowing_system.accdb
```

使用方式：

1. 使用 Microsoft Access 開啟 `equipment_borrowing_system.accdb`。
2. 開啟後進入主選單表單：

```text
F_MainMenu
```

3. 可透過主選單按鈕開啟資料瀏覽、借用申請、故障回報、維修紀錄與查詢表單。

注意：Access 端使用 `Users` 表對應 Logical Schema 中的 `User` relation，原因是 `User` 在 Access 中可能與保留字或系統名稱衝突。

Access 檔案內已包含資料表、測試資料、關聯、查詢 Query 與 Form 表單，不需要另外設定 ODBC 或連接 MySQL。

## 6. 9 題查詢對應頁面

### 原題 1：查詢某會員之設備借用紀錄

PHP 頁面：

```text
member_borrow_records.php
```

Access 表單：

```text
F_Q1_MemberBorrowRecords
```

### 原題 2：查詢某設備之使用與維護歷程

PHP 頁面：

```text
manager_statistics.php
```

Access 表單：

```text
F_Q2_EquipmentBorrowHistory
F_Q2_EquipmentMaintenanceHistory
```

### 原題 3：查詢目前逾期未歸還之設備清單

PHP 頁面：

```text
manager_statistics.php
```

Access 表單：

```text
F_Q3_OverdueBorrowRecords
```

### 原題 4：統計各類型設備於指定期間內之使用率與故障率

PHP 頁面：

```text
manager_statistics.php
```

Access 表單：

```text
F_Q4_CategoryUsageFaultStats
```

### 額外查詢 1：查詢某會員目前仍在審核中的借用申請

PHP 頁面：

```text
member_applications.php
```

Access 表單：

```text
F_Q5_PendingApplicationsByMember
```

### 額外查詢 2：查詢近一個月內提出且目前已核准的借用申請數量

PHP 頁面：

```text
manager_statistics.php
```

Access 表單：

```text
F_Q6_ApprovedApplicationsLastMonth
```

### 額外查詢 3：查詢從未被借用過的設備清單

PHP 頁面：

```text
manager_statistics.php
```

Access 表單：

```text
F_Q7_NeverBorrowedEquipment
```

### 額外查詢 4：查詢有故障回報但尚未建立維修紀錄的設備異常案件

PHP 頁面：

```text
manager_statistics.php
```

Access 表單：

```text
F_Q8_FaultWithoutMaintenance
```

### 額外查詢 5：查詢各設備類型目前可借用設備數量

PHP 頁面：

```text
manager_statistics.php
```

Access 表單：

```text
F_Q9_AvailableEquipmentByCategory
```

## 7. 常見問題

### Q1：網站無法連線資料庫

請確認：

- XAMPP MySQL 是否已啟動
- `equipment_borrowing_system` 資料庫是否已匯入
- `config/db.php` 的帳號密碼是否正確

### Q2：phpMyAdmin 匯入 SQL 失敗

請確認是否使用：

```text
database/schema_and_data.sql
```

此檔會自動重建資料庫並匯入測試資料。

### Q3：Access 打開後沒有看到主選單

請到左側表單區手動開啟：

```text
F_MainMenu
```

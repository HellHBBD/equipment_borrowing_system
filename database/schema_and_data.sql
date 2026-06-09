-- schema_and_data.sql
-- Purpose:
-- 1. Drop and recreate database equipment_borrowing_system
-- 2. Create all tables from final schema
-- 3. Insert expanded seed data
--
-- WARNING:
-- Running this file will DELETE the existing equipment_borrowing_system database
-- and rebuild it from scratch.

SET FOREIGN_KEY_CHECKS = 0;
DROP DATABASE IF EXISTS equipment_borrowing_system;
SET FOREIGN_KEY_CHECKS = 1;

-- =========================================================
-- Schema
-- =========================================================

CREATE DATABASE IF NOT EXISTS equipment_borrowing_system
    DEFAULT CHARACTER SET utf8mb4
    DEFAULT COLLATE utf8mb4_unicode_ci;

USE equipment_borrowing_system;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS MaintenanceRecord;
DROP TABLE IF EXISTS FaultReport;
DROP TABLE IF EXISTS BorrowRecord;
DROP TABLE IF EXISTS BorrowApplication;
DROP TABLE IF EXISTS Equipment;
DROP TABLE IF EXISTS EquipmentCategory;
DROP TABLE IF EXISTS Manager;
DROP TABLE IF EXISTS Member;
DROP TABLE IF EXISTS `User`;

SET FOREIGN_KEY_CHECKS = 1;

-- =========================================================
-- 1. User
-- =========================================================
CREATE TABLE `User` (
    User_ID INT AUTO_INCREMENT,
    Name VARCHAR(50) NOT NULL,
    Account VARCHAR(50) NOT NULL,
    Password VARCHAR(255) NOT NULL,

    PRIMARY KEY (User_ID),
    UNIQUE (Account)
) ENGINE=InnoDB;
-- =========================================================
-- 2. Member subtype
-- =========================================================
CREATE TABLE Member (
    Member_ID INT NOT NULL,

    PRIMARY KEY (Member_ID),

    FOREIGN KEY (Member_ID)
        REFERENCES `User`(User_ID)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB;

-- =========================================================
-- 3. Manager subtype
-- =========================================================
CREATE TABLE Manager (
    Manager_ID INT NOT NULL,
    Role VARCHAR(50) NOT NULL,

    PRIMARY KEY (Manager_ID),

    FOREIGN KEY (Manager_ID)
        REFERENCES `User`(User_ID)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB;

-- =========================================================
-- 4. EquipmentCategory
-- =========================================================
CREATE TABLE EquipmentCategory (
    EquipmentCategory_ID INT AUTO_INCREMENT,
    Category_Name VARCHAR(50) NOT NULL,

    PRIMARY KEY (EquipmentCategory_ID),
    UNIQUE (Category_Name)
) ENGINE=InnoDB;
-- =========================================================
-- 5. Equipment
-- =========================================================
CREATE TABLE Equipment (
    Equipment_ID INT AUTO_INCREMENT,
    EquipmentCategory_ID INT NOT NULL,
    Equipment_Name VARCHAR(100) NOT NULL,
    Specification VARCHAR(255) NOT NULL,
    Location VARCHAR(100) NOT NULL,
    Borrow_rule VARCHAR(255) NOT NULL,
    Available_Status VARCHAR(20) NOT NULL DEFAULT 'Available',

    PRIMARY KEY (Equipment_ID),

    CHECK (
        Available_Status IN (
            'Available',
            'Borrowed',
            'Maintenance',
            'Disabled',
            'Lost'
        )
    ),

    FOREIGN KEY (EquipmentCategory_ID)
        REFERENCES EquipmentCategory(EquipmentCategory_ID)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB;

-- =========================================================
-- 6. BorrowApplication
-- =========================================================
CREATE TABLE BorrowApplication (
    Application_ID INT AUTO_INCREMENT,
    Member_ID INT NOT NULL,
    Equipment_ID INT NOT NULL,
    Manager_ID INT NOT NULL,
    Apply_Date DATE NOT NULL,
    Purpose VARCHAR(255) NOT NULL,
    Borrow_Date DATE NOT NULL,
    Due_Date DATE NOT NULL,
    Apply_Status VARCHAR(20) NOT NULL DEFAULT 'Pending',

    PRIMARY KEY (Application_ID),

    CHECK (
        Apply_Status IN (
            'Pending',
            'Approved',
            'Rejected'
        )
    ),

    CHECK (
        Borrow_Date >= Apply_Date
    ),

    CHECK (
        Due_Date >= Borrow_Date
    ),

    FOREIGN KEY (Member_ID)
        REFERENCES Member(Member_ID)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    FOREIGN KEY (Equipment_ID)
        REFERENCES Equipment(Equipment_ID)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    FOREIGN KEY (Manager_ID)
        REFERENCES Manager(Manager_ID)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB;
-- =========================================================
-- 7. BorrowRecord
-- =========================================================
CREATE TABLE BorrowRecord (
    Borrow_ID INT AUTO_INCREMENT,
    Application_ID INT NOT NULL,
    Actual_Return_Date DATE NULL,
    Record_Status VARCHAR(20) NOT NULL DEFAULT 'Borrowed',
    Return_Check_Result VARCHAR(20) NULL,

    PRIMARY KEY (Borrow_ID),
    UNIQUE (Application_ID),

    CHECK (
        Record_Status IN (
            'Borrowed',
            'Returned',
            'Overdue'
        )
    ),

    CHECK (
        Return_Check_Result IS NULL
        OR Return_Check_Result IN (
            'Normal',
            'Damaged',
            'Lost'
        )
    ),

    FOREIGN KEY (Application_ID)
        REFERENCES BorrowApplication(Application_ID)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB;



-- =========================================================
-- 8. FaultReport
-- =========================================================
CREATE TABLE FaultReport (
    Report_ID INT AUTO_INCREMENT,
    Member_ID INT NOT NULL,
    Equipment_ID INT NOT NULL,
    Borrow_ID INT NULL,
    Report_Date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Description TEXT NOT NULL,
    Fault_Status VARCHAR(20) NOT NULL DEFAULT 'Open',

    PRIMARY KEY (Report_ID),

    CHECK (
        Fault_Status IN (
            'Open',
            'Processing',
            'Resolved'
        )
    ),

    FOREIGN KEY (Member_ID)
        REFERENCES Member(Member_ID)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    FOREIGN KEY (Equipment_ID)
        REFERENCES Equipment(Equipment_ID)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    FOREIGN KEY (Borrow_ID)
        REFERENCES BorrowRecord(Borrow_ID)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB;
-- =========================================================
-- 9. MaintenanceRecord
-- =========================================================
CREATE TABLE MaintenanceRecord (
    Maintenance_ID INT AUTO_INCREMENT,
    Equipment_ID INT NOT NULL,
    Manager_ID INT NOT NULL,
    Report_ID INT NULL,
    Maintenance_Date DATE NOT NULL,
    Consumables VARCHAR(255) NULL,
    Result VARCHAR(255) NOT NULL,

    PRIMARY KEY (Maintenance_ID),

    FOREIGN KEY (Equipment_ID)
        REFERENCES Equipment(Equipment_ID)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    FOREIGN KEY (Manager_ID)
        REFERENCES Manager(Manager_ID)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    FOREIGN KEY (Report_ID)
        REFERENCES FaultReport(Report_ID)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB;

-- =========================================================
-- Seed data
-- =========================================================

-- seed.sql
-- Compatible with final schema:
-- User / Member / Manager / EquipmentCategory / Equipment /
-- BorrowApplication / BorrowRecord / FaultReport / MaintenanceRecord
--
-- This file intentionally does NOT insert CompensationRecord, because the final schema
-- does not include a CompensationRecord table.
--
-- Safe to run repeatedly after schema.sql has been imported.

USE equipment_borrowing_system;

SET FOREIGN_KEY_CHECKS = 0;

DELETE FROM MaintenanceRecord;
DELETE FROM FaultReport;
DELETE FROM BorrowRecord;
DELETE FROM BorrowApplication;
DELETE FROM Equipment;
DELETE FROM EquipmentCategory;
DELETE FROM Manager;
DELETE FROM Member;
DELETE FROM `User`;

SET FOREIGN_KEY_CHECKS = 1;

-- Use dynamic dates so "recent month", overdue, borrowed, and returned cases
-- still work when the demo is run later.
SET @today = CURDATE();

-- =========================================================
-- 1. Users
--    1-12   = members
--    101-110 = managers
-- =========================================================
INSERT INTO `User` (User_ID, Name, Account, Password) VALUES
(1, '王小明', 'member1', '1234'),
(2, '李佳穎', 'member2', '1234'),
(3, '陳冠宇', 'member3', '1234'),
(4, '林雅婷', 'member4', '1234'),
(5, '張志豪', 'member5', '1234'),
(6, '黃怡君', 'member6', '1234'),
(7, '吳宗翰', 'member7', '1234'),
(8, '劉佩蓉', 'member8', '1234'),
(9, '蔡承恩', 'member9', '1234'),
(10, '楊子萱', 'member10', '1234'),
(11, '許博文', 'member11', '1234'),
(12, '鄭心怡', 'member12', '1234'),

(101, '林主任', 'manager1', '1234'),
(102, '陳助教', 'manager2', '1234'),
(103, '王技士', 'manager3', '1234'),
(104, '張秘書', 'manager4', '1234'),
(105, '黃老師', 'manager5', '1234'),
(106, '李助教', 'manager6', '1234'),
(107, '吳管理員', 'manager7', '1234'),
(108, '蔡技術員', 'manager8', '1234'),
(109, '劉組長', 'manager9', '1234'),
(110, '鄭助理', 'manager10', '1234');

INSERT INTO Member (Member_ID) VALUES
(1), (2), (3), (4), (5), (6),
(7), (8), (9), (10), (11), (12);

INSERT INTO Manager (Manager_ID, Role) VALUES
(101, '系統管理者'),
(102, '設備管理者'),
(103, '維修管理者'),
(104, '借用審核者'),
(105, '實驗室管理者'),
(106, '歸還檢查者'),
(107, '耗材管理者'),
(108, '維修登錄者'),
(109, '賠償管理者'),
(110, '統計管理者');

-- =========================================================
-- 2. Equipment categories
-- =========================================================
INSERT INTO EquipmentCategory (EquipmentCategory_ID, Category_Name) VALUES
(1, '筆記型電腦'),
(2, '攝影設備'),
(3, '實驗量測設備'),
(4, '投影設備'),
(5, '音訊設備'),
(6, '網路設備'),
(7, '機械工具'),
(8, '電子零件工具'),
(9, '儲存設備'),
(10, '安全防護設備');

-- =========================================================
-- 3. Equipment
--    Includes Available / Borrowed / Maintenance / Disabled / Lost cases.
--    Equipment 15, 22, 25 are intentionally never borrowed.
-- =========================================================
INSERT INTO Equipment
(Equipment_ID, EquipmentCategory_ID, Equipment_Name, Specification, Location, Borrow_rule, Available_Status) VALUES
(1, 1, 'ASUS ZenBook', 'Intel i7 / 16GB RAM / 512GB SSD', '系辦A室', '限借7天', 'Available'),
(2, 1, 'MacBook Air M2', 'Apple M2 / 8GB RAM / 256GB SSD', '系辦A室', '限借5天', 'Borrowed'),
(3, 1, 'Dell Latitude 5440', 'Intel i5 / 16GB RAM / 512GB SSD', '系辦B室', '限借7天', 'Available'),
(4, 1, 'Lenovo ThinkPad X1', 'Intel i7 / 16GB RAM / 1TB SSD', '系辦B室', '限借7天', 'Borrowed'),

(5, 2, 'Canon EOS R50', '4K錄影 / 24MP', '媒體室', '限借3天', 'Available'),
(6, 2, 'Sony A6400', 'APS-C / 4K錄影', '媒體室', '限借3天', 'Maintenance'),
(7, 2, 'GoPro Hero 12', '5.3K錄影 / 防水', '媒體室', '限借3天', 'Available'),

(8, 3, '示波器', '100MHz / 2 Channel', '實驗室101', '限借2天', 'Available'),
(9, 3, '訊號產生器', '20MHz Function Generator', '實驗室101', '限借2天', 'Borrowed'),
(10, 3, '電源供應器', '0-30V / 5A', '實驗室101', '限借2天', 'Maintenance'),

(11, 4, 'EPSON 投影機', 'Full HD / HDMI', '教室201', '限借1天', 'Available'),
(12, 4, 'BenQ 4K 投影機', '4K / HDMI / USB-C', '教室202', '限借1天', 'Borrowed'),

(13, 5, '無線麥克風組', '雙頻道 / 充電式', '器材室', '限借1天', 'Available'),
(14, 5, '混音器', '8軌輸入 / USB介面', '器材室', '限借2天', 'Maintenance'),

(15, 6, '無線分享器', 'WiFi 6 / Gigabit', '網管室', '限借7天', 'Disabled'),
(16, 6, '網路交換器', '24 Port Gigabit Switch', '網管室', '限借7天', 'Available'),

(17, 7, '電鑽工具組', '12V充電式', '工坊', '限借2天', 'Available'),

(18, 8, '焊接工具組', '烙鐵 / 錫線 / 吸錫器', '實驗室102', '限借1天', 'Borrowed'),

(19, 9, '外接硬碟', '2TB USB 3.0', '系辦B室', '限借7天', 'Lost'),
(20, 9, 'SSD 外接盒', 'M.2 NVMe USB-C', '系辦B室', '限借7天', 'Available'),

(21, 10, '護目鏡組', '10入 / 防霧', '安全櫃', '限借1天', 'Available'),

(22, 2, '三腳架', '鋁合金 / 160cm', '媒體室', '限借3天', 'Available'),
(23, 7, '3D 印表機', 'PLA / 0.4mm nozzle', '工坊', '需管理者陪同使用', 'Maintenance'),
(24, 4, '雷射筆', '紅光 / USB充電', '系辦A室', '限借1天', 'Available'),
(25, 1, 'iPad Air', 'M1 / 64GB / WiFi', '系辦A室', '限借5天', 'Available');

-- =========================================================
-- 4. Borrow applications
--    Contains Approved / Pending / Rejected.
--    Application 10 + 11 are renewal test data for equipment 18.
-- =========================================================
INSERT INTO BorrowApplication
(Application_ID, Member_ID, Equipment_ID, Manager_ID, Apply_Date, Purpose, Borrow_Date, Due_Date, Apply_Status) VALUES
(1, 1, 1, 101, DATE_SUB(@today, INTERVAL 60 DAY), '專題報告製作', DATE_SUB(@today, INTERVAL 59 DAY), DATE_SUB(@today, INTERVAL 52 DAY), 'Approved'),
(2, 2, 2, 102, DATE_SUB(@today, INTERVAL 5 DAY), '影片剪輯作業', DATE_SUB(@today, INTERVAL 4 DAY), DATE_ADD(@today, INTERVAL 3 DAY), 'Approved'),
(3, 3, 5, 103, DATE_SUB(@today, INTERVAL 45 DAY), '活動攝影', DATE_SUB(@today, INTERVAL 44 DAY), DATE_SUB(@today, INTERVAL 41 DAY), 'Approved'),
(4, 4, 6, 104, DATE_SUB(@today, INTERVAL 40 DAY), '實驗紀錄拍攝', DATE_SUB(@today, INTERVAL 39 DAY), DATE_SUB(@today, INTERVAL 36 DAY), 'Rejected'),
(5, 5, 8, 105, DATE_SUB(@today, INTERVAL 38 DAY), '電路波形量測', DATE_SUB(@today, INTERVAL 37 DAY), DATE_SUB(@today, INTERVAL 35 DAY), 'Approved'),
(6, 6, 9, 106, DATE_SUB(@today, INTERVAL 20 DAY), '訊號測試', DATE_SUB(@today, INTERVAL 19 DAY), DATE_SUB(@today, INTERVAL 15 DAY), 'Approved'),
(7, 7, 11, 107, DATE_SUB(@today, INTERVAL 32 DAY), '課堂簡報', DATE_SUB(@today, INTERVAL 31 DAY), DATE_SUB(@today, INTERVAL 30 DAY), 'Approved'),
(8, 8, 13, 108, DATE_SUB(@today, INTERVAL 28 DAY), '系上活動主持', DATE_SUB(@today, INTERVAL 27 DAY), DATE_SUB(@today, INTERVAL 26 DAY), 'Approved'),
(9, 9, 17, 109, DATE_SUB(@today, INTERVAL 2 DAY), '模型製作', DATE_ADD(@today, INTERVAL 1 DAY), DATE_ADD(@today, INTERVAL 3 DAY), 'Pending'),

-- Renewal pair: old record ended, new record currently borrowed.
(10, 10, 18, 110, DATE_SUB(@today, INTERVAL 10 DAY), '焊接練習', DATE_SUB(@today, INTERVAL 9 DAY), DATE_SUB(@today, INTERVAL 1 DAY), 'Approved'),
(11, 10, 18, 104, DATE_SUB(@today, INTERVAL 2 DAY), '續借：原 Borrow_ID = 10', @today, DATE_ADD(@today, INTERVAL 7 DAY), 'Approved'),

(12, 11, 21, 101, DATE_SUB(@today, INTERVAL 25 DAY), '安全實驗課', DATE_SUB(@today, INTERVAL 24 DAY), DATE_SUB(@today, INTERVAL 23 DAY), 'Approved'),
(13, 12, 10, 102, DATE_SUB(@today, INTERVAL 18 DAY), '電路測試', DATE_SUB(@today, INTERVAL 17 DAY), DATE_SUB(@today, INTERVAL 14 DAY), 'Approved'),
(14, 1, 7, 103, DATE_SUB(@today, INTERVAL 12 DAY), '攝影輔助', DATE_SUB(@today, INTERVAL 11 DAY), DATE_SUB(@today, INTERVAL 8 DAY), 'Approved'),
(15, 2, 20, 104, DATE_SUB(@today, INTERVAL 1 DAY), '資料備份', DATE_ADD(@today, INTERVAL 1 DAY), DATE_ADD(@today, INTERVAL 5 DAY), 'Pending'),
(16, 3, 3, 105, DATE_SUB(@today, INTERVAL 3 DAY), '期末報告', DATE_ADD(@today, INTERVAL 2 DAY), DATE_ADD(@today, INTERVAL 7 DAY), 'Rejected'),
(17, 4, 12, 106, DATE_SUB(@today, INTERVAL 6 DAY), '大型教室簡報', DATE_SUB(@today, INTERVAL 5 DAY), DATE_ADD(@today, INTERVAL 1 DAY), 'Approved'),
(18, 5, 14, 107, DATE_SUB(@today, INTERVAL 23 DAY), '音訊測試', DATE_SUB(@today, INTERVAL 22 DAY), DATE_SUB(@today, INTERVAL 20 DAY), 'Approved'),
(19, 6, 16, 108, DATE_SUB(@today, INTERVAL 30 DAY), '網路實驗', DATE_SUB(@today, INTERVAL 29 DAY), DATE_SUB(@today, INTERVAL 22 DAY), 'Approved'),
(20, 7, 19, 109, DATE_SUB(@today, INTERVAL 35 DAY), '資料搬移', DATE_SUB(@today, INTERVAL 34 DAY), DATE_SUB(@today, INTERVAL 27 DAY), 'Approved'),
(21, 8, 4, 110, DATE_SUB(@today, INTERVAL 14 DAY), '專題開發', DATE_SUB(@today, INTERVAL 13 DAY), DATE_SUB(@today, INTERVAL 5 DAY), 'Approved'),
(22, 9, 22, 101, DATE_SUB(@today, INTERVAL 1 DAY), '攝影腳架借用', DATE_ADD(@today, INTERVAL 2 DAY), DATE_ADD(@today, INTERVAL 5 DAY), 'Pending'),
(23, 10, 23, 102, DATE_SUB(@today, INTERVAL 8 DAY), '列印模型', DATE_SUB(@today, INTERVAL 7 DAY), DATE_SUB(@today, INTERVAL 5 DAY), 'Rejected'),
(24, 11, 24, 103, DATE_SUB(@today, INTERVAL 16 DAY), '報告簡報', DATE_SUB(@today, INTERVAL 15 DAY), DATE_SUB(@today, INTERVAL 14 DAY), 'Approved'),
(25, 12, 6, 104, DATE_SUB(@today, INTERVAL 27 DAY), '攝影設備測試', DATE_SUB(@today, INTERVAL 26 DAY), DATE_SUB(@today, INTERVAL 23 DAY), 'Approved'),
(26, 1, 25, 105, DATE_SUB(@today, INTERVAL 1 DAY), '課堂展示', DATE_ADD(@today, INTERVAL 1 DAY), DATE_ADD(@today, INTERVAL 4 DAY), 'Pending'),
(27, 2, 5, 106, DATE_SUB(@today, INTERVAL 9 DAY), '社團活動攝影', DATE_SUB(@today, INTERVAL 8 DAY), DATE_SUB(@today, INTERVAL 5 DAY), 'Approved'),
(28, 3, 1, 107, DATE_SUB(@today, INTERVAL 7 DAY), '程式設計課展示', DATE_SUB(@today, INTERVAL 6 DAY), DATE_SUB(@today, INTERVAL 1 DAY), 'Approved'),
(29, 4, 3, 108, DATE_SUB(@today, INTERVAL 4 DAY), '資料庫期末簡報', DATE_ADD(@today, INTERVAL 1 DAY), DATE_ADD(@today, INTERVAL 6 DAY), 'Pending'),
(30, 5, 11, 109, DATE_SUB(@today, INTERVAL 3 DAY), '期末報告投影', DATE_SUB(@today, INTERVAL 2 DAY), DATE_ADD(@today, INTERVAL 1 DAY), 'Approved');

-- =========================================================
-- 5. Borrow records
--    Only approved applications have records.
-- =========================================================
INSERT INTO BorrowRecord
(Borrow_ID, Application_ID, Actual_Return_Date, Record_Status, Return_Check_Result) VALUES
(1, 1, DATE_SUB(@today, INTERVAL 53 DAY), 'Returned', 'Normal'),
(2, 2, NULL, 'Borrowed', NULL),
(3, 3, DATE_SUB(@today, INTERVAL 41 DAY), 'Returned', 'Normal'),
(4, 5, DATE_SUB(@today, INTERVAL 34 DAY), 'Returned', 'Damaged'),
(5, 6, NULL, 'Overdue', NULL),
(6, 7, DATE_SUB(@today, INTERVAL 30 DAY), 'Returned', 'Normal'),
(7, 8, DATE_SUB(@today, INTERVAL 26 DAY), 'Returned', 'Normal'),
(8, 10, DATE_SUB(@today, INTERVAL 1 DAY), 'Returned', 'Normal'),
(9, 11, NULL, 'Borrowed', NULL),
(10, 12, DATE_SUB(@today, INTERVAL 23 DAY), 'Returned', 'Normal'),
(11, 13, NULL, 'Overdue', NULL),
(12, 14, DATE_SUB(@today, INTERVAL 8 DAY), 'Returned', 'Damaged'),
(13, 17, NULL, 'Borrowed', NULL),
(14, 18, DATE_SUB(@today, INTERVAL 19 DAY), 'Returned', 'Damaged'),
(15, 19, DATE_SUB(@today, INTERVAL 22 DAY), 'Returned', 'Normal'),
(16, 20, DATE_SUB(@today, INTERVAL 26 DAY), 'Returned', 'Lost'),
(17, 21, NULL, 'Overdue', NULL),
(18, 24, DATE_SUB(@today, INTERVAL 14 DAY), 'Returned', 'Normal'),
(19, 25, DATE_SUB(@today, INTERVAL 22 DAY), 'Returned', 'Damaged'),
(20, 27, DATE_SUB(@today, INTERVAL 5 DAY), 'Returned', 'Normal'),
(21, 28, DATE_SUB(@today, INTERVAL 1 DAY), 'Returned', 'Normal'),
(22, 30, NULL, 'Borrowed', NULL);

-- =========================================================
-- 6. Fault reports
--    Some have maintenance records; some intentionally do not.
-- =========================================================
INSERT INTO FaultReport
(Report_ID, Member_ID, Equipment_ID, Borrow_ID, Report_Date, Description, Fault_Status) VALUES
(1, 5, 8, 4, CONCAT(DATE_SUB(@today, INTERVAL 34 DAY), ' 10:30:00'), '示波器 CH1 訊號不穩定', 'Resolved'),
(2, 6, 9, 5, CONCAT(DATE_SUB(@today, INTERVAL 14 DAY), ' 14:00:00'), '訊號產生器無法正常輸出波形', 'Processing'),
(3, 10, 18, 9, CONCAT(DATE_SUB(@today, INTERVAL 1 DAY), ' 16:20:00'), '焊接工具組烙鐵頭溫度不穩定', 'Open'),
(4, 3, 5, 3, CONCAT(DATE_SUB(@today, INTERVAL 41 DAY), ' 09:10:00'), '相機電池接觸不良', 'Resolved'),
(5, 5, 14, 14, CONCAT(DATE_SUB(@today, INTERVAL 19 DAY), ' 11:40:00'), '混音器第 3 軌輸入雜訊明顯', 'Processing'),
(6, 8, 13, 7, CONCAT(DATE_SUB(@today, INTERVAL 26 DAY), ' 15:30:00'), '麥克風偶爾斷訊', 'Resolved'),
(7, 12, 10, 11, CONCAT(DATE_SUB(@today, INTERVAL 13 DAY), ' 13:15:00'), '電源供應器電壓顯示異常', 'Open'),
(8, 2, 2, 2, CONCAT(DATE_SUB(@today, INTERVAL 2 DAY), ' 18:00:00'), '筆電充電器接頭鬆動', 'Open'),
(9, 7, 11, 6, CONCAT(DATE_SUB(@today, INTERVAL 30 DAY), ' 12:20:00'), '投影機遙控器無反應', 'Resolved'),
(10, 7, 19, 16, CONCAT(DATE_SUB(@today, INTERVAL 26 DAY), ' 16:45:00'), '外接硬碟遺失', 'Resolved'),
(11, 8, 4, 17, CONCAT(DATE_SUB(@today, INTERVAL 4 DAY), ' 10:00:00'), 'ThinkPad 螢幕偶爾閃爍', 'Open'),
(12, 11, 21, 10, CONCAT(DATE_SUB(@today, INTERVAL 23 DAY), ' 09:50:00'), '護目鏡鏡片刮傷', 'Resolved'),
(13, 12, 6, 19, CONCAT(DATE_SUB(@today, INTERVAL 22 DAY), ' 17:10:00'), 'Sony A6400 快門反應延遲', 'Processing'),
(14, 1, 7, 12, CONCAT(DATE_SUB(@today, INTERVAL 8 DAY), ' 19:20:00'), 'GoPro 外殼卡榫鬆動', 'Open'),
(15, 4, 12, 13, CONCAT(DATE_SUB(@today, INTERVAL 1 DAY), ' 08:40:00'), 'BenQ 投影機風扇聲音偏大', 'Open'),
(16, 5, 11, 22, CONCAT(@today, ' 10:15:00'), 'EPSON 投影畫面偏黃', 'Open');

-- =========================================================
-- 7. Maintenance records
--    Reports 2, 3, 7, 8, 11, 14, 15, 16 have no maintenance record,
--    so "fault reports without maintenance" queries will return data.
-- =========================================================
INSERT INTO MaintenanceRecord
(Maintenance_ID, Equipment_ID, Manager_ID, Report_ID, Maintenance_Date, Consumables, Result) VALUES
(1, 8, 103, 1, DATE_SUB(@today, INTERVAL 33 DAY), '更換探棒接頭', '維修完成，功能正常'),
(2, 5, 108, 4, DATE_SUB(@today, INTERVAL 40 DAY), '更換電池座', '維修完成'),
(3, 14, 107, 5, DATE_SUB(@today, INTERVAL 18 DAY), '更換音源線', '仍需進一步檢測'),
(4, 13, 108, 6, DATE_SUB(@today, INTERVAL 25 DAY), '更換接收器電池', '測試正常'),
(5, 11, 106, 9, DATE_SUB(@today, INTERVAL 29 DAY), '更換遙控器電池', '功能正常'),
(6, 19, 109, 10, DATE_SUB(@today, INTERVAL 25 DAY), NULL, '設備遺失，已登錄損失'),
(7, 21, 107, 12, DATE_SUB(@today, INTERVAL 22 DAY), '更換護目鏡鏡片', '已完成更換'),
(8, 6, 108, 13, DATE_SUB(@today, INTERVAL 21 DAY), '清潔快門機構', '維修中，需再測試');

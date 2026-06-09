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

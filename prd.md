# Product Requirements Document (PRD)

# **Teacher Workbook & Worksheet Management System**

### **(PHP + MDBootstrap + MySQL)**

**Version:** 1.0

**Technology Stack:** Same as Previous Project (PHP + MDBootstrap + MySQL)

This PRD follows the same technology stack and architectural approach as the previously provided Digital Product Download Website PRD (PHP, MDBootstrap, MySQL, PHP Sessions, responsive design, and admin dashboard). 

---

# 1. Introduction

## 1.1 Purpose

The Teacher Workbook & Worksheet Management System is a web-based application designed to help schools digitize teachers' daily lesson planning (Workbook) and student worksheet management.

The system enables teachers to:

* Create Daily Lesson Plans (Workbook)
* Upload Student Worksheets
* Organize worksheets by Class and Subject
* Store all academic records securely
* Manage previous lesson plans
* Print lesson plans
* Generate reports

The application provides separate login panels for:

* Super Admin
* Admin
* Teacher

Every activity is stored inside the MySQL database and controlled by the administration.

---

# 1.2 Technology Stack

| Layer          | Technology                                        |
| -------------- | ------------------------------------------------- |
| Frontend UI    | PHP + MDBootstrap                                 |
| Backend        | PHP (Native or Laravel / CodeIgniter Recommended) |
| Database       | MySQL                                             |
| Authentication | PHP Sessions                                      |
| Responsive UI  | MDBootstrap                                       |
| File Upload    | PHP                                               |
| Storage        | Server Storage                                    |
| Reports        | PDF Export                                        |
| Responsive     | Desktop, Tablet & Mobile                          |

---

# 1.3 Scope

The application includes

* Teacher Login
* Admin Login
* Super Admin Login
* Workbook Management
* Worksheet Management
* Teacher Management
* Class Management
* Subject Management
* Academic Year Management
* Reports
* User Management
* File Upload
* Dashboard

---

# 2. Goals

* Replace paper workbook
* Digital lesson planning
* Digital worksheet repository
* Easy worksheet sharing
* Track daily teaching
* Improve classroom planning
* Secure document storage
* Role-based access
* Centralized management
* Responsive design

---

# 3. User Roles

---

## 3.1 Super Admin

Can manage everything.

Permissions

* Dashboard
* School Settings
* Academic Years
* Classes
* Subjects
* Sections
* Teachers
* Admins
* Roles
* Permissions
* Workbook
* Worksheet
* Reports
* User Management
* Database Backup
* System Settings

---

## 3.2 Admin

Can manage

* Teachers
* Classes
* Subjects
* Workbook
* Worksheet
* Reports
* Assign Teachers
* View Activities
* Approve Worksheets

Cannot

* Delete Super Admin
* Modify System Settings

---

## 3.3 Teacher

Can

Login

View Assigned Classes

View Assigned Subjects

Create Workbook

Create Worksheet

Edit Own Workbook

Edit Own Worksheet

Upload Files

Download Own Files

Print Lesson Plans

View Reports

Cannot

Access other teacher's workbook

Delete system data

Manage users

---

# 4. Site Modules

---

## Login Module

* Super Admin Login
* Admin Login
* Teacher Login
* Forgot Password
* Change Password

---

# Dashboard

Displays

Today's Lessons

Today's Worksheets

Pending Worksheets

Completed Lessons

Recent Activities

Quick Statistics

Notifications

---

# Teacher Management

Admin can

Add Teacher

Edit Teacher

Delete Teacher

Assign

Class

Section

Subject

Academic Year

Status

---

Teacher Profile

Contains

Photo

Name

Email

Phone

Qualification

Department

Assigned Subjects

Assigned Classes

Status

---

# Academic Year Management

Admin can create

2026-2027

2027-2028

Active Year

Archive Previous Years

---

# Class Management

Examples

Nursery

LKG

UKG

Grade 1

Grade 2

...

Grade 12

---

# Subject Management

Examples

English

Mathematics

Science

Social

Computer

Nepali

GK

Moral Education

---

# Teacher Assignment

Assign

Teacher

↓

Class

↓

Section

↓

Subject

Teachers can only see assigned subjects.

---

# Workbook Module (Daily Lesson Plan)

Teachers create workbook daily.

Each Workbook Contains

Workbook Date

Teacher Name

Academic Year

Class

Section

Subject

Period

Chapter

Topic

Lesson Title

Study Materials Used

Learning Objectives

Teaching Methodology

Teaching Activities

Student Activities

Assessment Method

Homework

Remarks

Next Lesson Plan

Status

Draft

Submitted

Approved

Rejected

Print Option

PDF Export

---

# Workbook Workflow

Teacher Login

↓

Select Class

↓

Select Subject

↓

Select Date

↓

Fill Lesson Plan

↓

Save

↓

Submit

↓

Admin Review

↓

Approved

---

# Worksheet Module

Teachers create worksheets.

Each Worksheet Contains

Worksheet Title

Academic Year

Class

Section

Subject

Chapter

Topic

Description

Instructions

Difficulty Level

Total Marks

Time Duration

Upload PDF

Upload DOC

Upload Images

Upload ZIP

Answer Key

Publish Date

Expiry Date

Status

Draft

Published

Archived

---

# Worksheet Categories

Practice Worksheet

Homework Worksheet

Revision Worksheet

Class Test

Unit Test

Project

Assignment

Activity Sheet

---

# Worksheet Search

Search By

Class

Subject

Teacher

Topic

Academic Year

Date

Keyword

---

# Worksheet Download

Students (future)

Teachers

Admin

Can download uploaded worksheets.

---

# Reports Module

Workbook Reports

Teacher-wise

Class-wise

Subject-wise

Monthly

Weekly

Academic Year

Worksheet Reports

Uploads

Downloads

Published

Pending

Archived

---

# Notifications

Teacher receives

Workbook Approved

Workbook Rejected

Worksheet Approved

Assignment Updated

New Subject Assigned

---

# Activity Logs

Store

Login

Logout

Workbook Created

Workbook Updated

Worksheet Uploaded

Worksheet Deleted

Admin Approval

---

# Search Module

Global Search

Teacher

Workbook

Worksheet

Subject

Class

Topic

---

# Admin Dashboard Modules

Dashboard

Teacher Management

Admin Management

Class Management

Subject Management

Academic Year

Workbook Management

Worksheet Management

Reports

Notifications

User Management

Roles

Permissions

Settings

Activity Logs

Profile

Backup

---

# Database Tables

users

roles

permissions

teachers

admins

academic_years

classes

sections

subjects

teacher_assignments

workbooks

workbook_details

worksheets

worksheet_files

lesson_plans

notifications

activity_logs

reports

settings

media

login_logs

departments

teacher_profiles

school_settings

---

# Workbook Table

Fields

id

teacher_id

academic_year

class_id

section_id

subject_id

period

lesson_date

chapter

topic

lesson_title

study_material

learning_objectives

teaching_method

teaching_activity

student_activity

assessment

homework

remarks

status

created_at

updated_at

---

# Worksheet Table

Fields

id

teacher_id

academic_year

class_id

section_id

subject_id

worksheet_title

chapter

topic

description

instructions

difficulty

marks

duration

file_path

answer_key

publish_date

expiry_date

status

created_at

updated_at

---

# 5. User Flow

Teacher Login

↓

Dashboard

↓

Assigned Classes

↓

Assigned Subjects

↓

Create Workbook

↓

Submit

↓

Admin Approval

↓

Workbook Stored

↓

Create Worksheet

↓

Upload File

↓

Admin Approval

↓

Published

---

# 6. Admin Flow

Admin Login

↓

Dashboard

↓

Manage Teachers

↓

Assign Subjects

↓

Review Workbook

↓

Review Worksheet

↓

Approve

↓

Publish

↓

Generate Reports

---

# 7. Super Admin Flow

Super Admin Login

↓

Create Admin

↓

Create Teachers

↓

Create Classes

↓

Create Subjects

↓

Assign Teachers

↓

Monitor Activities

↓

Backup Database

↓

Generate Reports

---

# 8. Non-Functional Requirements

Security

* Password hashing
* CSRF Protection
* SQL Injection Protection
* XSS Protection
* Role-Based Access Control
* Secure File Upload Validation

Performance

* Fast dashboard loading
* Pagination for workbook and worksheet lists
* Optimized MySQL indexes

Usability

* Fully Responsive
* Mobile Friendly
* Tablet Friendly
* Desktop Friendly

Compatibility

* Chrome
* Firefox
* Edge
* Safari

Backup

* Daily Database Backup
* File Backup

---

# 9. Development Phases

### Phase 1 – Foundation

* Project Setup
* Authentication
* User Roles
* Database Schema

### Phase 2 – Master Data

* Teachers
* Classes
* Subjects
* Academic Years
* Assignments

### Phase 3 – Workbook Module

* Daily Lesson Plan
* Draft & Submit Workflow
* Print & PDF Export

### Phase 4 – Worksheet Module

* Worksheet Creation
* File Upload
* Approval Workflow
* Search & Download

### Phase 5 – Reports & Notifications

* Workbook Reports
* Worksheet Reports
* Activity Logs
* Notifications

### Phase 6 – Admin Dashboard

* User Management
* Roles & Permissions
* Analytics
* Backup & Settings

### Phase 7 – Testing & Deployment

* Security Testing
* Responsive Testing
* Performance Optimization
* Production Deployment

---

# 10. Future Enhancements

* Student Portal for downloading worksheets
* Parent Portal for viewing homework
* Teacher Mobile App (Android/iOS)
* AI-assisted lesson plan suggestions
* Online worksheet builder (MCQs, fill-in-the-blanks, matching, true/false)
* Automatic worksheet grading for objective questions
* Calendar integration for lesson planning
* Email and SMS notifications
* Multi-school support
* REST API for integration with School ERP systems

This PRD maintains the same technology stack, layered architecture, and structured documentation style as your previous PHP + MDBootstrap + MySQL projects while adapting the functionality to a dedicated Teacher Workbook & Worksheet Management System. 

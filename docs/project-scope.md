# Project Scope

Source: `docs/L5DC_Mobile_App_Development_Assignment_2158_1_QP_55783.pdf`
(Qualification: NCC Education Level 5 Diploma in Computing — Mobile App Development, Paper 2182-1)

## What is being built

A **fitness tracking mobile application for Android** that lets users:

- Track daily exercise routines
- Log workouts (at minimum: **running, cycling, weightlifting**)
- Set fitness goals and monitor progress over time
- View detailed statistics and analytics per activity
- Register and log in
- Have all user data stored **securely on a MySQL server via a PHP-based web service**

Higher grades require extending beyond the basics with extra activities and advanced
analytics / personalised insights.

> This repository (`fitness-app-laravel`) is the **PHP/Laravel + MySQL web service** that
> backs the Android client. The Android app itself is built separately in Android Studio.

## Assessment tasks (report + app)

| Task | Marks | Focus |
|------|-------|-------|
| Task 1 | 15 | Scope and position of mobile apps: characteristics, scope/limitations, multi-platform |
| Task 2 | 15 | Architectures, platforms, languages, tools: native vs cross-platform |
| Task 3 | 15 | Planning and design: SDLC, specification, UI design, wireframes, interaction flows |
| Task 4 | 40 | Development: Android Studio, RecyclerView, FloatingActionButton, Geolocation, **MySQL database** |
| Task 5 | 15 | OOP in Kotlin/Android: encapsulation, inheritance, polymorphism (3 inheritance examples) |

## Deliverables

- Completed Fitness Tracking App project and source code
- Written report addressing Tasks 1–5
- Printed + electronic copy, Statement and Confirmation of Own Work attached
- **2,500 words** (±10%), Harvard referencing

## Implications for this backend

- Provide REST/JSON endpoints for **registration, login, and authentication**
- Persist **users, activities/workouts, goals, and progress** in MySQL
- Support the three core activity types plus extensible custom activities
- Return **statistics/analytics** data the Android client can display
- Store credentials securely (hashed passwords, token-based auth)
- Keep the API stable and documented for the Android team

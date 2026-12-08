# Architecture and UML models

Lead Architect: Nayem Jabed Omor

These are the system models for the DEU Study Room Booking System. Each diagram is kept as a Mermaid source file (`uml/*.mmd`) and as a picture (`uml/*.png`). GitHub draws the Mermaid diagrams below automatically.

## Context diagram

What is inside the system boundary and who uses it.

```mermaid
flowchart LR
  student(["Student"])
  staff(["Study room office staff"])
  subgraph boundary ["System boundary"]
    direction TB
    sys["DEU Study Room Booking System<br/>(PHP web application)"]
    db[("MySQL database")]
    sys <--> db
  end
  student -- "search, book, check in / out,<br/>read notices" --> sys
  staff -- "monitor, cancel bookings,<br/>manage rooms, notices, students" --> sys
  sys -. "interface font" .-> cdn["jsDelivr CDN"]
  sys -. "mailto: support links" .-> help["Help desk e-mail"]
  portal["Student portal (SSO)"] -. "planned integration" .-> sys
```

Picture: [`uml/context-diagram.png`](uml/context-diagram.png) · Source: [`uml/context-diagram.mmd`](uml/context-diagram.mmd)

## Sequence diagram: Book a room

The primary use case, including the database locks that prevent double booking.

```mermaid
sequenceDiagram
  autonumber
  actor S as Student
  participant B as Browser
  participant C as booking_action.php<br/>(controller)
  participant D as booking.php<br/>(domain rules)
  participant DB as MySQL (InnoDB)
  S->>B: Choose room, date, time and purpose, agree to rules
  B->>C: POST action=create (+ CSRF token)
  C->>C: require_login(), verify_csrf()
  C->>D: create_booking(user, input)
  D->>D: Validate purpose, time window, participant IDs
  D->>DB: BEGIN
  D->>DB: SELECT room ... FOR UPDATE
  D->>DB: SELECT user ... FOR UPDATE
  D->>DB: No-shows in last 30 days? Minutes booked that day?
  D->>DB: Overlapping room or personal bookings?
  alt A rule is violated
    D->>DB: ROLLBACK
    D-->>C: throw BookingError("reason")
    C-->>B: 302 back to form, error message, input kept
  else All rules pass
    D->>DB: INSERT booking (status = reserved)
    D->>DB: COMMIT
    C-->>B: 302 to My Bookings with confirmation
  end
  B-->>S: Result shown (with check-in reminder)
```

Picture: [`uml/sequence-book-a-room.png`](uml/sequence-book-a-room.png) · Source: [`uml/sequence-book-a-room.mmd`](uml/sequence-book-a-room.mmd)

## State machine: booking lifecycle

The five states of a booking and what moves it between them.

```mermaid
stateDiagram-v2
  direction LR
  [*] --> reserved: student books
  reserved --> checked_in: check in (10 min before to 15 min after start)
  reserved --> cancelled: student cancels before start / staff cancels
  reserved --> no_show: no check-in 15 min after start
  checked_in --> completed: end time reached / early check-out
  checked_in --> cancelled: staff cancels
  completed --> [*]
  cancelled --> [*]
  no_show --> [*]
```

Picture: [`uml/booking-state-machine.png`](uml/booking-state-machine.png) · Source: [`uml/booking-state-machine.mmd`](uml/booking-state-machine.mmd)

## Class diagram

Core classes, their attributes and relationships.

```mermaid
classDiagram
  direction LR
  class User {
    +int id
    +string studentId
    +string name
    +string email
    +Role role
    +int defaultFloor
    +bool darkMode
    +DateTime noshowResetAt
    +isAdmin() bool
  }
  class Room {
    +int id
    +string code
    +int floor
    +string wing
    +int capacity
    +int mapSlot
    +bool hasProjector
    +bool hasMonitor
    +bool isActive
  }
  class Booking {
    +int id
    +Date bookingDate
    +Time startTime
    +Time endTime
    +string purpose
    +int headcount
    +BookingStatus status
  }
  class BookingStatus {
    <<enumeration>>
    reserved
    checked_in
    completed
    cancelled
    no_show
  }
  class Notice {
    +int id
    +Category category
    +string title
    +string body
    +bool isPinned
  }
  class AdminLogEntry {
    +int id
    +string action
    +string detail
    +DateTime createdAt
  }
  class BookingService {
    <<module booking.php>>
    +createBooking()
    +cancelBooking()
    +checkIn()
    +checkOut()
    +extend()
    +reschedule()
    +syncStates()
    +roomsLiveStatus()
  }
  class AdminService {
    <<module admin.php>>
    +cancelAsStaff()
    +overview()
    +validateRoom()
    +log()
  }
  class Clock {
    +now()$ DateTime
    +freeze(at)$
  }
  User "1" --> "0..*" Booking : makes
  Room "1" --> "0..*" Booking : is booked in
  Booking --> BookingStatus
  User "1" --> "0..*" AdminLogEntry : records
  BookingService ..> Booking : creates and updates
  BookingService ..> Clock : reads time
  AdminService ..> BookingService : reuses rules
  AdminService ..> AdminLogEntry : writes
```

Picture: [`uml/class-diagram.png`](uml/class-diagram.png) · Source: [`uml/class-diagram.mmd`](uml/class-diagram.mmd)

## Entity-relationship diagram

The MySQL tables and how they relate.

```mermaid
erDiagram
  USERS ||--o{ BOOKINGS : makes
  ROOMS ||--o{ BOOKINGS : "is booked in"
  USERS ||--o{ ADMIN_LOG : records
  USERS {
    int id PK
    varchar student_id UK
    varchar email UK
    enum role
    datetime noshow_reset_at
  }
  ROOMS {
    smallint id PK
    varchar code UK
    tinyint floor
    tinyint capacity
    tinyint map_slot
    tinyint is_active
  }
  BOOKINGS {
    int id PK
    smallint room_id FK
    int user_id FK
    date booking_date
    time start_time
    time end_time
    enum status
    int cancelled_by
  }
  NOTICES {
    int id PK
    enum category
    varchar title
    tinyint is_pinned
  }
  ADMIN_LOG {
    int id PK
    int admin_id FK
    varchar action
    varchar detail
  }
```

Picture: [`uml/er-diagram.png`](uml/er-diagram.png) · Source: [`uml/er-diagram.mmd`](uml/er-diagram.mmd)

## Layered architecture (development view)

How the code is split into layers.

```mermaid
flowchart TB
  browser(["Browser"])
  subgraph C ["Page controllers"]
    direction LR
    c1["index, book, bookings,<br/>notices, settings, admin"]
    c2["booking_action, admin_action,<br/>login, logout"]
  end
  subgraph P ["Presentation"]
    direction LR
    p1["views/*.php"]
    p2["includes/ui.php"]
  end
  subgraph D ["Domain"]
    direction LR
    d1["booking.php<br/>rules + state machine"]
    d2["admin.php<br/>staff commands"]
    d3["auth.php<br/>sessions + roles"]
  end
  subgraph I ["Infrastructure"]
    direction LR
    i1["db.php (PDO)"]
    i2["helpers.php<br/>CSRF, Clock"]
    i3["config.php"]
  end
  db[("MySQL")]
  browser --> C
  C --> P
  C --> D
  D --> I
  I --> db
```

Picture: [`uml/layered-architecture.png`](uml/layered-architecture.png) · Source: [`uml/layered-architecture.mmd`](uml/layered-architecture.mmd)

## Deployment diagram (physical view)

Where each part runs.

```mermaid
flowchart LR
  subgraph clients ["Client devices"]
    pc["Laptop / lab PC<br/>Chrome, Safari, Edge"]
    phone["Phone browser"]
  end
  subgraph server ["Department web server"]
    apache["Apache 2.4 + PHP 8.x"]
    mysql[("MySQL 8<br/>deu_room_booking")]
    apache -- "PDO over localhost:3306" --> mysql
  end
  pc -- HTTPS --> apache
  phone -- HTTPS --> apache
  pc -. "font CSS" .-> cdn["jsDelivr CDN"]
  gh["GitHub + Actions CI"] -. "tested release" .-> apache
```

Picture: [`uml/deployment.png`](uml/deployment.png) · Source: [`uml/deployment.mmd`](uml/deployment.mmd)

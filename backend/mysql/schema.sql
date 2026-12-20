CREATE DATABASE IF NOT EXISTS sac_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sac_app;

CREATE TABLE users (
  id CHAR(36) PRIMARY KEY,
  email VARCHAR(255) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  email_verified_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE sessions (
  id CHAR(64) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE profiles (
  id CHAR(36) PRIMARY KEY,
  username VARCHAR(24) NOT NULL UNIQUE,
  display_name VARCHAR(80) NOT NULL DEFAULT '',
  avatar_url TEXT NULL,
  bio TEXT NULL,
  account_type ENUM('personal','business') NOT NULL DEFAULT 'personal',
  business_category VARCHAR(120) NULL,
  website TEXT NULL,
  contact_email VARCHAR(255) NULL,
  phone VARCHAR(50) NULL,
  location VARCHAR(255) NULL,
  is_private BOOLEAN NOT NULL DEFAULT FALSE,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE connections (
  id CHAR(36) PRIMARY KEY,
  requester_id CHAR(36) NOT NULL,
  addressee_id CHAR(36) NOT NULL,
  status ENUM('pending','accepted') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY requester_addressee (requester_id, addressee_id),
  CHECK (requester_id <> addressee_id),
  FOREIGN KEY (requester_id) REFERENCES profiles(id) ON DELETE CASCADE,
  FOREIGN KEY (addressee_id) REFERENCES profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE content (
  id CHAR(36) PRIMARY KEY,
  author_id CHAR(36) NOT NULL,
  type ENUM('post','reel','story','tweet','event','ticket','news') NOT NULL,
  title VARCHAR(255) NOT NULL DEFAULT '',
  description TEXT NOT NULL,
  body TEXT NULL,
  media_url TEXT NULL,
  media_kind VARCHAR(30) NULL,
  cover_url TEXT NULL,
  category VARCHAR(120) NULL,
  starts_at DATETIME NULL,
  location VARCHAR(255) NULL,
  online_link TEXT NULL,
  price DECIMAL(10,2) DEFAULT 0,
  quantity INT NULL,
  registration_deadline DATETIME NULL,
  expires_at DATETIME NULL,
  music_title VARCHAR(255) NULL,
  music_artist VARCHAR(255) NULL,
  audience ENUM('everyone','connections','close_friends') NOT NULL DEFAULT 'everyone',
  alt_text TEXT NULL,
  tagged TEXT NULL,
  hide_likes BOOLEAN NOT NULL DEFAULT FALSE,
  comments_off BOOLEAN NOT NULL DEFAULT FALSE,
  `filter` VARCHAR(120) NULL,
  aspect VARCHAR(30) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX content_created_idx (created_at),
  INDEX content_author_idx (author_id),
  FOREIGN KEY (author_id) REFERENCES profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE comments (
  id CHAR(36) PRIMARY KEY,
  content_id CHAR(36) NOT NULL,
  author_id CHAR(36) NOT NULL,
  body VARCHAR(2000) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (content_id) REFERENCES content(id) ON DELETE CASCADE,
  FOREIGN KEY (author_id) REFERENCES profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE likes (
  content_id CHAR(36) NOT NULL,
  user_id CHAR(36) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (content_id, user_id),
  FOREIGN KEY (content_id) REFERENCES content(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE saves (
  content_id CHAR(36) NOT NULL,
  user_id CHAR(36) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (content_id, user_id),
  FOREIGN KEY (content_id) REFERENCES content(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE story_views (
  content_id CHAR(36) NOT NULL,
  user_id CHAR(36) NOT NULL,
  PRIMARY KEY (content_id, user_id),
  FOREIGN KEY (content_id) REFERENCES content(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE bookings (
  id CHAR(36) PRIMARY KEY,
  content_id CHAR(36) NOT NULL,
  user_id CHAR(36) NOT NULL,
  quantity INT NOT NULL DEFAULT 1,
  reference VARCHAR(30) NOT NULL UNIQUE,
  status VARCHAR(30) NOT NULL DEFAULT 'reserved',
  payment_status VARCHAR(30) NOT NULL DEFAULT 'unpaid',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CHECK (quantity BETWEEN 1 AND 20),
  FOREIGN KEY (content_id) REFERENCES content(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id CHAR(36) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  actor_id CHAR(36) NULL,
  kind VARCHAR(60) NOT NULL,
  content_id CHAR(36) NULL,
  `read` BOOLEAN NOT NULL DEFAULT FALSE,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES profiles(id) ON DELETE CASCADE,
  FOREIGN KEY (actor_id) REFERENCES profiles(id) ON DELETE CASCADE,
  FOREIGN KEY (content_id) REFERENCES content(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE messages (
  id CHAR(36) PRIMARY KEY,
  sender_id CHAR(36) NOT NULL,
  recipient_id CHAR(36) NOT NULL,
  body VARCHAR(4000) NOT NULL,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX messages_participants (sender_id, recipient_id, created_at),
  FOREIGN KEY (sender_id) REFERENCES profiles(id) ON DELETE CASCADE,
  FOREIGN KEY (recipient_id) REFERENCES profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

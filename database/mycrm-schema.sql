-- MyCRM database structure only (crm_ tables). No data, no keys. Safe to share.
-- Table prefix wp_ is the local default; the plugin creates these tables itself on activation via dbDelta.
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `wp_crm_activities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_activities` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `lead_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned DEFAULT '0',
  `type` varchar(40) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_520_ci,
  `old_value` varchar(120) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `new_value` varchar(120) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `lead_id` (`lead_id`),
  KEY `type_created` (`type`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_crm_audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_audit_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT '0',
  `action` varchar(80) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `object_type` varchar(60) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `object_id` bigint unsigned DEFAULT '0',
  `details` text COLLATE utf8mb4_unicode_520_ci,
  `ip_hash` varchar(64) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `action_created` (`action`,`created_at`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_crm_calls`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_calls` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `lead_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned DEFAULT '0',
  `direction` varchar(20) COLLATE utf8mb4_unicode_520_ci DEFAULT 'outgoing',
  `disposition` varchar(60) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `duration_seconds` int DEFAULT '0',
  `notes` text COLLATE utf8mb4_unicode_520_ci,
  `recording_url` varchar(500) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `provider` varchar(60) COLLATE utf8mb4_unicode_520_ci DEFAULT 'manual',
  `provider_call_id` varchar(120) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `called_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  `recording_file` varchar(190) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `consent` tinyint(1) NOT NULL DEFAULT '0',
  `device_id` bigint unsigned DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `lead_id` (`lead_id`),
  KEY `user_id` (`user_id`),
  KEY `user_called` (`user_id`,`called_at`),
  KEY `called_at` (`called_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_crm_devices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_devices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `name` varchar(190) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `platform` varchar(40) COLLATE utf8mb4_unicode_520_ci DEFAULT 'android',
  `token_hash` varchar(128) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `pairing_code_hash` varchar(128) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `pairing_expires_at` datetime DEFAULT NULL,
  `last_seen_at` datetime DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_520_ci DEFAULT 'pending',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_crm_followups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_followups` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `lead_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT 'Follow-up call',
  `due_at` datetime NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_520_ci DEFAULT 'pending',
  `outcome` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `completed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_status_due` (`user_id`,`status`,`due_at`),
  KEY `lead_id` (`lead_id`),
  KEY `status_due` (`status`,`due_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_crm_lead_tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_lead_tags` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `lead_id` bigint unsigned NOT NULL,
  `tag` varchar(80) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `created_by` bigint unsigned DEFAULT '0',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `lead_tag` (`lead_id`,`tag`),
  KEY `tag` (`tag`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_crm_leads`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_leads` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(190) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `phone` varchar(32) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT '',
  `whatsapp` varchar(32) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `email` varchar(190) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `city` varchar(120) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `company` varchar(190) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `source` varchar(60) COLLATE utf8mb4_unicode_520_ci DEFAULT 'manual',
  `campaign` varchar(190) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `product_interest` varchar(190) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `budget` varchar(80) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `stage` varchar(40) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT 'new',
  `disposition` varchar(60) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `rejection_reason` varchar(60) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `deal_value` decimal(14,2) DEFAULT '0.00',
  `assigned_to` bigint unsigned DEFAULT '0',
  `created_by` bigint unsigned DEFAULT '0',
  `team_id` bigint unsigned DEFAULT '0',
  `channel_partner_id` bigint unsigned DEFAULT '0',
  `project_id` bigint unsigned DEFAULT '0',
  `requirement_type` varchar(20) COLLATE utf8mb4_unicode_520_ci DEFAULT 'buy',
  `property_type` varchar(40) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `bhk` varchar(20) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `budget_min` decimal(14,2) DEFAULT '0.00',
  `budget_max` decimal(14,2) DEFAULT '0.00',
  `preferred_location` varchar(190) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `project_interest` varchar(190) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `site_visit_at` datetime DEFAULT NULL,
  `next_followup_at` datetime DEFAULT NULL,
  `last_activity_at` datetime DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_520_ci,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `whatsapp_opt_in` tinyint(1) NOT NULL DEFAULT '1',
  `site_visit_done_by` bigint unsigned DEFAULT '0',
  `whatsapp_consent_status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT 'unknown',
  `whatsapp_consent_source` varchar(60) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `whatsapp_consent_at` datetime DEFAULT NULL,
  `visit_feedback` text COLLATE utf8mb4_unicode_520_ci,
  `booking_checklist` text COLLATE utf8mb4_unicode_520_ci,
  `archived` tinyint(1) NOT NULL DEFAULT '0',
  `email_opt_out` tinyint(1) NOT NULL DEFAULT '0',
  `booked_at` datetime DEFAULT NULL,
  `site_visit_done_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `phone` (`phone`),
  KEY `assigned_stage` (`assigned_to`,`stage`),
  KEY `stage` (`stage`),
  KEY `next_followup` (`next_followup_at`),
  KEY `source` (`source`),
  KEY `team_id` (`team_id`),
  KEY `channel_partner_id` (`channel_partner_id`),
  KEY `booked_at` (`booked_at`),
  KEY `site_visit_done_at` (`site_visit_done_at`),
  KEY `created_at` (`created_at`),
  KEY `site_visit_at` (`site_visit_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_crm_media`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_media` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entity_type` varchar(40) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `entity_id` bigint unsigned NOT NULL,
  `role` varchar(40) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT 'gallery',
  `attachment_id` bigint unsigned DEFAULT '0',
  `url` text COLLATE utf8mb4_unicode_520_ci,
  `alt_text` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `sort_order` int NOT NULL DEFAULT '0',
  `is_cover` tinyint(1) NOT NULL DEFAULT '0',
  `created_by` bigint unsigned DEFAULT '0',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `entity` (`entity_type`,`entity_id`,`role`),
  KEY `attachment_id` (`attachment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_crm_notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_notifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `body` text COLLATE utf8mb4_unicode_520_ci,
  `lead_id` bigint unsigned DEFAULT '0',
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_read` (`user_id`,`is_read`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_crm_projects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_projects` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `developer_name` varchar(190) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `city` varchar(120) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `location` varchar(190) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `possession_date` varchar(60) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `status` varchar(40) COLLATE utf8mb4_unicode_520_ci DEFAULT 'active',
  `description` text COLLATE utf8mb4_unicode_520_ci,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_crm_properties`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_properties` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `listing_type` varchar(20) COLLATE utf8mb4_unicode_520_ci DEFAULT 'sale',
  `property_type` varchar(40) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `bhk` varchar(20) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `price` decimal(14,2) DEFAULT '0.00',
  `city` varchar(120) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `location` varchar(190) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `project_name` varchar(190) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `project_id` bigint unsigned DEFAULT '0',
  `unit_no` varchar(60) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `floor` varchar(40) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `area_sqft` decimal(10,2) DEFAULT '0.00',
  `photos` text COLLATE utf8mb4_unicode_520_ci,
  `status` varchar(30) COLLATE utf8mb4_unicode_520_ci DEFAULT 'available',
  `description` text COLLATE utf8mb4_unicode_520_ci,
  `created_by` bigint unsigned DEFAULT '0',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `status` (`status`),
  KEY `project_id` (`project_id`),
  KEY `city` (`city`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_crm_smart_lists`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_smart_lists` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(190) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `filters_json` text COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `created_by` bigint unsigned DEFAULT '0',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_crm_targets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_targets` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL DEFAULT '0',
  `team_id` bigint unsigned NOT NULL DEFAULT '0',
  `period_month` char(7) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `calls_target` int NOT NULL DEFAULT '0',
  `connected_target` int NOT NULL DEFAULT '0',
  `site_visits_target` int NOT NULL DEFAULT '0',
  `bookings_target` int NOT NULL DEFAULT '0',
  `revenue_target` decimal(14,2) NOT NULL DEFAULT '0.00',
  `created_by` bigint unsigned DEFAULT '0',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_team_period` (`user_id`,`team_id`,`period_month`),
  KEY `period_month` (`period_month`),
  KEY `team_id` (`team_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_crm_teams`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_teams` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(190) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `leader_id` bigint unsigned DEFAULT '0',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_crm_workflow_runs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_workflow_runs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workflow_id` bigint unsigned NOT NULL,
  `lead_id` bigint unsigned NOT NULL,
  `status` varchar(30) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT 'running',
  `current_node` varchar(80) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `context_json` longtext COLLATE utf8mb4_unicode_520_ci,
  `event_key` varchar(190) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `wait_event` varchar(60) COLLATE utf8mb4_unicode_520_ci DEFAULT '',
  `next_run_at` datetime DEFAULT NULL,
  `timeout_at` datetime DEFAULT NULL,
  `attempts` int NOT NULL DEFAULT '0',
  `step_count` int NOT NULL DEFAULT '0',
  `depth` int NOT NULL DEFAULT '0',
  `started_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `event_key` (`event_key`),
  KEY `status_next` (`status`,`next_run_at`),
  KEY `workflow_lead` (`workflow_id`,`lead_id`),
  KEY `wait_event` (`wait_event`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_crm_workflow_steps`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_workflow_steps` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `run_id` bigint unsigned NOT NULL,
  `node_id` varchar(80) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `node_type` varchar(60) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `status` varchar(30) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_520_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `run_id` (`run_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_crm_workflow_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_workflow_versions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workflow_id` bigint unsigned NOT NULL,
  `version` int NOT NULL,
  `graph_json` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `created_by` bigint unsigned DEFAULT '0',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `workflow_version` (`workflow_id`,`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_crm_workflows`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_crm_workflows` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(190) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_520_ci,
  `status` varchar(20) COLLATE utf8mb4_unicode_520_ci NOT NULL DEFAULT 'draft',
  `trigger_type` varchar(60) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `graph_json` longtext COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `version` int NOT NULL DEFAULT '1',
  `is_preset` tinyint(1) DEFAULT '0',
  `created_by` bigint unsigned DEFAULT '0',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `status_trigger` (`status`,`trigger_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;


=== WP Service Workflow Manager ===
Contributors: openai
Tags: service-management, workflow, technician, job-management, field-service
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later

Create reusable service workflows, assign jobs to technicians, collect field evidence, and track job completion from WordPress.

== Description ==

WP Service Workflow Manager helps service businesses manage repeatable field-service jobs.

Features:
* Create reusable workflow templates such as AC Servicing, Plumbing, Cleaning, and CCTV Installation.
* Define ordered workflow steps.
* Define workflow-specific custom fields.
* Create jobs and assign technicians.
* Provide a mobile-friendly technician portal using [service_job_portal].
* Let technicians complete steps, add notes, and upload photos.
* Track progress and activity history.
* Record customer confirmation from the administrator portal.
* Store data locally in WordPress. No paid API or external SaaS is required.

== Installation ==

1. Upload the plugin ZIP through Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Open Service Workflow in the WordPress admin menu.
4. Create and publish a workflow.
5. Create and publish a service job, choose the workflow and assign a technician.
6. Create a WordPress page named Technician Portal and add [service_job_portal].
7. Give technicians the Service Technician role and assign jobs to their accounts.

== Usage ==

Workflow steps are entered one per line.

Custom fields use one field per line:
Field label|text|required
Field label|textarea|optional

Supported field types: text, textarea, number, date, email.

== Important notes ==

* This is an initial MVP. Test on a staging website before using it for live business operations.
* The technician portal requires users to log in.
* Photos uploaded by technicians are stored in the WordPress Media Library.
* Customer confirmation is currently recorded by an administrator; it is not an electronic signature.
* This version does not send email, SMS or WhatsApp notifications.
* Use HTTPS and configure appropriate WordPress user access.
* Back up your website before updating or uninstalling plugins.

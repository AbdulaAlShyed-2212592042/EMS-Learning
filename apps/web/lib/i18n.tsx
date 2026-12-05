"use client";

import {
  createContext,
  useCallback,
  useContext,
  useMemo,
  useState,
  type ReactNode,
} from "react";
import type { Locale } from "./locale";
export type { Locale } from "./locale";

const bengali = {
  "EMS": "EMS",
  "English": "English",
  "API:": "API:",
  "(HTTP": "(HTTP",
  "Failed:": "ব্যর্থ:",
  "Administrative screens are hidden for this role. The API independently enforces all permissions.": "এই ভূমিকার জন্য প্রশাসনিক পর্দাগুলো লুকানো। API প্রতিটি অনুমতি আলাদাভাবে কার্যকর করে।",
  "Absent": "অনুপস্থিত",
  "Academic record sections": "শিক্ষাগত নথির বিভাগ",
  "Attendance type": "উপস্থিতির ধরন",
  "Name, employee ID, phone or department": "নাম, কর্মী আইডি, ফোন বা বিভাগ",
  "Finance summary": "অর্থের সারসংক্ষেপ",
  "Name, student ID, phone or guardian": "নাম, শিক্ষার্থী আইডি, ফোন বা অভিভাবক",
  "Mother, father, guardian": "মা, বাবা, অভিভাবক",
  "API readiness could not be retrieved. Check that the API and its dependencies are running.": "API প্রস্তুতি যাচাই করা যায়নি। API ও এর নির্ভরতাগুলো চালু আছে কি না দেখুন।",
  "Application navigation": "অ্যাপ্লিকেশন নেভিগেশন",
  "Dashboard": "ড্যাশবোর্ড",
  "Language": "ভাষা",
  "API": "API",
  "Academic and lifecycle reports": "শিক্ষা ও শিক্ষার্থী-অবস্থা প্রতিবেদন",
  "Academic context": "শিক্ষাবিষয়ক তথ্য",
  "Academic history": "শিক্ষাগত ইতিহাস",
  "Academic placement": "শিক্ষাগত অবস্থান",
  "Academic records": "শিক্ষাগত নথি",
  "Academic result": "শিক্ষাগত ফলাফল",
  "Academic session": "শিক্ষাবর্ষের সেশন",
  "Academic structure setup": "শিক্ষা কাঠামো সেটআপ",
  "Academic year": "শিক্ষাবর্ষ",
  "Academic years and class levels": "শিক্ষাবর্ষ ও শ্রেণির স্তর",
  "Action": "কাজ",
  "Actions": "কার্যক্রম",
  "Active": "সক্রিয়",
  "Active enrollment": "সক্রিয় ভর্তি",
  "Add academic year": "শিক্ষাবর্ষ যোগ করুন",
  "Add an active teacher employee record before assigning class teachers.": "শ্রেণিশিক্ষক নিয়োগের আগে একজন সক্রিয় শিক্ষক-কর্মীর রেকর্ড যোগ করুন।",
  "Add assignment": "নিয়োগ যোগ করুন",
  "Add class": "শ্রেণি যোগ করুন",
  "Add class level": "শ্রেণির স্তর যোগ করুন",
  "Add department": "বিভাগ যোগ করুন",
  "Add group": "গ্রুপ যোগ করুন",
  "Add qualification": "যোগ্যতা যোগ করুন",
  "Add section": "শাখা যোগ করুন",
  "Add session": "সেশন যোগ করুন",
  "Add shift": "শিফট যোগ করুন",
  "Add subject": "বিষয় যোগ করুন",
  "Address": "ঠিকানা",
  "Adjust an invoice": "চালান সমন্বয় করুন",
  "Adjustment type": "সমন্বয়ের ধরন",
  "Adjustments": "সমন্বয়সমূহ",
  "Admission documents": "ভর্তির নথি",
  "Admission form": "ভর্তির ফর্ম",
  "Admission status": "ভর্তির অবস্থা",
  "Admissions are created as pending applications and require an authorized approval.": "ভর্তির আবেদন অপেক্ষমাণ হিসেবে তৈরি হয় এবং অনুমোদিত ব্যক্তির অনুমোদন প্রয়োজন।",
  "Admissions, academic placement, student profiles and history.": "ভর্তি, শিক্ষাগত অবস্থান, শিক্ষার্থীর প্রোফাইল ও ইতিহাস।",
  "Admitted": "ভর্তি হয়েছে",
  "All": "সব",
  "All academic years": "সব শিক্ষাবর্ষ",
  "All class sections": "সব শ্রেণি-শাখা",
  "All classes": "সব শ্রেণি",
  "All matching active years": "সব মিলে যাওয়া সক্রিয় শিক্ষাবর্ষ",
  "All sections": "সব শাখা",
  "All sessions": "সব সেশন",
  "All statuses": "সব অবস্থা",
  "All types": "সব ধরন",
  "All years": "সব বছর",
  "Amount": "পরিমাণ",
  "Amount (BDT)": "পরিমাণ (টাকা)",
  "Amount in poisha": "পয়সায় পরিমাণ",
  "Annual": "বার্ষিক",
  "Apply filters": "ফিল্টার প্রয়োগ করুন",
  "Apply for leave": "ছুটির আবেদন করুন",
  "Approve": "অনুমোদন করুন",
  "Approve admission": "ভর্তি অনুমোদন করুন",
  "Approved": "অনুমোদিত",
  "Approved awards are recorded for history only; this module does not alter fees.": "অনুমোদিত বৃত্তি শুধু ইতিহাসে সংরক্ষিত হয়; এই মডিউল ফি পরিবর্তন করে না।",
  "Assign Accountant role": "হিসাবরক্ষকের ভূমিকা দিন",
  "Assign a fee to a student or class": "শিক্ষার্থী বা শ্রেণিতে ফি বরাদ্দ করুন",
  "Assign a fee to multiple students": "একাধিক শিক্ষার্থীকে ফি বরাদ্দ করুন",
  "Assign a finance approver": "অর্থ অনুমোদনকারী নিয়োগ করুন",
  "Assign class teacher": "শ্রেণিশিক্ষক নিয়োগ করুন",
  "Assign subject to class": "শ্রেণিতে বিষয় বরাদ্দ করুন",
  "Assign teacher": "শিক্ষক নিয়োগ করুন",
  "Assignment target": "বরাদ্দের লক্ষ্য",
  "Assigns the least-privilege Accountant role to an existing active EMS account. The new member signs in with their own credentials.": "একটি সক্রিয় EMS অ্যাকাউন্টে সীমিত-অনুমতির হিসাবরক্ষক ভূমিকা দেয়। নতুন সদস্য নিজের পরিচয়পত্র দিয়ে সাইন ইন করবেন।",
  "Attach an optional private PDF, JPEG, or PNG academic record. Uploaded documents use tenant-scoped download authorization.": "ঐচ্ছিক ব্যক্তিগত PDF, JPEG বা PNG শিক্ষাগত নথি যুক্ত করুন। আপলোড করা নথি শুধু সংশ্লিষ্ট প্রতিষ্ঠানের অনুমতিতে ডাউনলোড করা যায়।",
  "Attendance access unavailable": "উপস্থিতির প্রবেশাধিকার নেই",
  "Attendance date": "উপস্থিতির তারিখ",
  "Attendance is available after your institution is approved and your membership is active.": "আপনার প্রতিষ্ঠান অনুমোদিত এবং সদস্যপদ সক্রিয় হলে উপস্থিতি ব্যবহার করা যাবে।",
  "Attendance management": "উপস্থিতি ব্যবস্থাপনা",
  "Available capacity": "অবশিষ্ট আসন",
  "Award": "বৃত্তি",
  "Bank transfer": "ব্যাংক ট্রান্সফার",
  "Bengali name": "বাংলা নাম",
  "Billed": "মোট বিল",
  "Billing frequency": "বিলের সময়কাল",
  "Billing month": "বিলের মাস",
  "Billing period": "বিলের সময়কাল",
  "Birth certificate": "জন্ম সনদ",
  "Birth registration no.": "জন্ম নিবন্ধন নম্বর",
  "Birth registration number": "জন্ম নিবন্ধন নম্বর",
  "Bulk import admissions from CSV": "CSV থেকে একাধিক ভর্তি আমদানি করুন",
  "Bulk promotion": "একাধিক শিক্ষার্থীকে উত্তীর্ণ করুন",
  "CSV file": "CSV ফাইল",
  "CSV rows are validated independently. Invalid rows are reported without discarding valid admissions.": "প্রতিটি CSV সারি আলাদাভাবে যাচাই হয়। ভুল সারির প্রতিবেদন দেওয়া হয়, তবে সঠিক ভর্তিগুলো রাখা হয়।",
  "Cancel editing": "সম্পাদনা বাতিল করুন",
  "Cancellation reason:": "বাতিলের কারণ:",
  "Capacity": "ধারণক্ষমতা",
  "Cash": "নগদ",
  "Category": "বিভাগ",
  "Category name": "বিভাগের নাম",
  "Class": "শ্রেণি",
  "Class / Section / Roll": "শ্রেণি / শাখা / রোল",
  "Class / section": "শ্রেণি / শাখা",
  "Class capacity": "শ্রেণির ধারণক্ষমতা",
  "Class level": "শ্রেণির স্তর",
  "Class name or level": "শ্রেণির নাম বা স্তর",
  "Class subject offerings": "শ্রেণির বিষয়সমূহ",
  "Class teacher assignments": "শ্রেণিশিক্ষক নিয়োগ",
  "Class transfers": "শ্রেণি পরিবর্তন",
  "Clear filters": "ফিল্টার মুছুন",
  "Close": "বন্ধ করুন",
  "Close profile": "প্রোফাইল বন্ধ করুন",
  "Closed": "বন্ধ",
  "Code": "কোড",
  "Code (optional)": "কোড (ঐচ্ছিক)",
  "Collected this month": "এই মাসে আদায়",
  "Collected this year": "এই বছরে আদায়",
  "Collected today": "আজ আদায়",
  "Compulsory": "আবশ্যিক",
  "Configured departments and subjects": "নির্ধারিত বিভাগ ও বিষয়",
  "Contact": "যোগাযোগ",
  "Contract": "চুক্তিভিত্তিক",
  "Create an academic session and class before marking student attendance.": "শিক্ষার্থীর উপস্থিতি দেওয়ার আগে একটি শিক্ষাবর্ষের সেশন ও শ্রেণি তৈরি করুন।",
  "Create assignments atomically": "একসঙ্গে সব বরাদ্দ তৈরি করুন",
  "Create at least one academic session and class before submitting an admission.": "ভর্তির আবেদন জমা দেওয়ার আগে অন্তত একটি শিক্ষাবর্ষের সেশন ও শ্রেণি তৈরি করুন।",
  "Credit hours": "ক্রেডিট ঘণ্টা",
  "Current class": "বর্তমান শ্রেণি",
  "Current": "বর্তমান",
  "Current placement": "বর্তমান অবস্থান",
  "Daily and monthly report": "দৈনিক ও মাসিক প্রতিবেদন",
  "Date": "তারিখ",
  "Date of birth": "জন্মতারিখ",
  "Dates": "তারিখসমূহ",
  "Dates / reason": "তারিখ / কারণ",
  "Decision": "সিদ্ধান্ত",
  "Decision reason": "সিদ্ধান্তের কারণ",
  "Department": "বিভাগ",
  "Description": "বিবরণ",
  "Designation": "পদবি",
  "Designation / department": "পদবি / বিভাগ",
  "Details": "বিস্তারিত",
  "Development foundation": "উন্নয়ন ভিত্তি",
  "Discount": "ছাড়",
  "Display order": "প্রদর্শনের ক্রম",
  "Document": "নথি",
  "Document (PDF/JPEG/PNG, max 10 MB)": "নথি (PDF/JPEG/PNG, সর্বোচ্চ ১০ MB)",
  "Document category": "নথির বিভাগ",
  "Document type": "নথির ধরন",
  "Download": "ডাউনলোড",
  "Download PDF": "PDF ডাউনলোড",
  "Due": "বাকি",
  "Due day": "পরিশোধের দিন",
  "Edit": "সম্পাদনা",
  "Edit qualifications": "যোগ্যতা সম্পাদনা",
  "Education Management System": "শিক্ষা ব্যবস্থাপনা সিস্টেম",
  "Signing in…": "সাইন ইন করা হচ্ছে…",
  "Sign in": "সাইন ইন",
  "Importing…": "আমদানি করা হচ্ছে…",
  "Import CSV": "CSV আমদানি",
  "Saving…": "সংরক্ষণ করা হচ্ছে…",
  "Submit admission": "ভর্তির আবেদন জমা দিন",
  "Save attendance": "উপস্থিতি সংরক্ষণ",
  "My employee profile": "আমার কর্মী প্রোফাইল",
  "Employee profile": "কর্মী প্রোফাইল",
  "Resignation": "পদত্যাগ",
  "Termination": "চাকরির অবসান",
  "Record resignation": "পদত্যাগ নথিভুক্ত করুন",
  "Terminate employment": "চাকরির অবসান করুন",
  "Your institution registration is awaiting platform approval.": "আপনার প্রতিষ্ঠানের নিবন্ধন প্ল্যাটফর্মের অনুমোদনের অপেক্ষায়।",
  "This account has no active institution membership.": "এই অ্যাকাউন্টে সক্রিয় প্রতিষ্ঠান-সদস্যপদ নেই।",
  "Invoice adjustment approved.": "চালান সমন্বয় অনুমোদিত হয়েছে।",
  "Invoice adjustment rejected.": "চালান সমন্বয় প্রত্যাখ্যাত হয়েছে।",
  "Fee category deactivated.": "ফির বিভাগ নিষ্ক্রিয় করা হয়েছে।",
  "Fee category activated.": "ফির বিভাগ সক্রিয় করা হয়েছে।",
  "Edit fee category": "ফির বিভাগ সম্পাদনা",
  "Create fee category": "ফির বিভাগ তৈরি",
  "Save category changes": "বিভাগের পরিবর্তন সংরক্ষণ",
  "Save category": "বিভাগ সংরক্ষণ",
  "Deactivate": "নিষ্ক্রিয় করুন",
  "Activate": "সক্রিয় করুন",
  "Selected": "নির্বাচিত",
  "ok": "চালু",
  "database": "ডেটাবেস",
  "redis": "রেডিস",
  "Effective date": "কার্যকর হওয়ার তারিখ",
  "Effective from": "কার্যকর শুরু",
  "Elective": "ঐচ্ছিক",
  "Eligibility": "যোগ্যতা",
  "Eligibility is an explicit reviewed result. Until exam results are integrated, the academic decision is recorded by an authorized administrator.": "যোগ্যতা যাচাই করা ফলাফলের ভিত্তিতে নির্ধারিত হয়। পরীক্ষার ফল যুক্ত না হওয়া পর্যন্ত অনুমোদিত প্রশাসক শিক্ষাগত সিদ্ধান্ত নথিভুক্ত করবেন।",
  "Email": "ইমেইল",
  "Email address": "ইমেইল ঠিকানা",
  "Employee": "কর্মী",
  "Employee ID": "কর্মী আইডি",
  "Employee access unavailable": "কর্মী ব্যবস্থাপনায় প্রবেশাধিকার নেই",
  "Employee numbers are institution-unique. Leave the ID blank to have the API generate one.": "কর্মী নম্বর প্রতিষ্ঠানের মধ্যে অনন্য। আইডি ফাঁকা রাখলে API একটি নম্বর তৈরি করবে।",
  "Employee register": "কর্মী তালিকা",
  "Employee type": "কর্মীর ধরন",
  "Employment history": "চাকরির ইতিহাস",
  "Employment lifecycle": "চাকরির অবস্থা",
  "Employment status": "চাকরির অবস্থা",
  "Employment type": "চাকরির ধরন",
  "Ends": "শেষ",
  "Ends on": "শেষ হবে",
  "Enrollment and capacity report": "ভর্তি ও ধারণক্ষমতার প্রতিবেদন",
  "Enrollment history": "ভর্তির ইতিহাস",
  "Examination": "পরীক্ষা",
  "Existing account email": "বিদ্যমান অ্যাকাউন্টের ইমেইল",
  "Expires on": "মেয়াদ শেষ",
  "Export current page CSV": "বর্তমান পৃষ্ঠা CSV রপ্তানি",
  "Export filtered CSV": "ফিল্টার করা CSV রপ্তানি",
  "Export filtered report CSV": "ফিল্টার করা প্রতিবেদন CSV রপ্তানি",
  "Extend due date": "পরিশোধের সময় বাড়ান",
  "Failed": "অনুত্তীর্ণ",
  "Failed examination": "অনুত্তীর্ণ পরীক্ষার নাম",
  "Failed subject (required for failed result)": "অনুত্তীর্ণ বিষয় (ফল অনুত্তীর্ণ হলে আবশ্যক)",
  "Fee assignments": "ফি বরাদ্দ",
  "Fee categories": "ফির বিভাগ",
  "Fee category": "ফির বিভাগ",
  "Fees and payments": "ফি ও পরিশোধ",
  "Female": "নারী",
  "Field of study": "অধ্যয়নের বিষয়",
  "Finance access is available after institution approval and membership activation.": "প্রতিষ্ঠান অনুমোদন ও সদস্যপদ সক্রিয় হলে অর্থ ব্যবস্থাপনা ব্যবহার করা যাবে।",
  "Fixed amount (poisha)": "নির্দিষ্ট পরিমাণ (পয়সা)",
  "Frequency": "সময়কাল",
  "From": "শুরু",
  "Full name": "পূর্ণ নাম",
  "Gender": "লিঙ্গ",
  "Generate invoices": "চালান তৈরি করুন",
  "Generate monthly invoices": "মাসিক চালান তৈরি করুন",
  "Grace period (days)": "অতিরিক্ত সময় (দিন)",
  "Group": "গ্রুপ",
  "Group status": "গ্রুপের অবস্থা",
  "Guardian / parent": "অভিভাবক / পিতা-মাতা",
  "Guardian email": "অভিভাবকের ইমেইল",
  "Guardian name": "অভিভাবকের নাম",
  "Guardian phone": "অভিভাবকের ফোন",
  "Guardians": "অভিভাবকগণ",
  "Identity": "পরিচয়",
  "Import row errors": "আমদানি সারির ত্রুটি",
  "Inactive": "নিষ্ক্রিয়",
  "Individual promotion or repetition": "একক শিক্ষার্থীকে উত্তীর্ণ বা একই শ্রেণিতে রাখুন",
  "Initial teaching assignment (teachers only, optional)": "প্রাথমিক পাঠদান নিয়োগ (শুধু শিক্ষকের জন্য, ঐচ্ছিক)",
  "Institution": "প্রতিষ্ঠান",
  "Institution finance access unavailable": "প্রতিষ্ঠানের অর্থ ব্যবস্থাপনায় প্রবেশাধিকার নেই",
  "Institution-wide ledger access is limited to authorized administrators and accountants.": "প্রতিষ্ঠানের হিসাবখাতায় প্রবেশাধিকার অনুমোদিত প্রশাসক ও হিসাবরক্ষকদের জন্য সীমিত।",
  "Invoice": "চালান",
  "Invoice allocations": "চালানের বরাদ্দ",
  "Invoice details ·": "চালানের বিস্তারিত ·",
  "Invoice priority": "চালানের অগ্রাধিকার",
  "Invoice status": "চালানের অবস্থা",
  "Invoices": "চালানসমূহ",
  "Issue": "ইস্যু",
  "Issued": "ইস্যু হয়েছে",
  "Issued from": "ইস্যুর শুরু",
  "Issued through": "ইস্যুর শেষ",
  "Joining date": "যোগদানের তারিখ",
  "KB": "কেবি",
  "Keep current": "বর্তমানটি রাখুন",
  "Keep status": "অবস্থা অপরিবর্তিত রাখুন",
  "Late": "দেরি",
  "Late fee": "বিলম্ব ফি",
  "Late-fee waiver": "বিলম্ব ফি মওকুফ",
  "Leave applications": "ছুটির আবেদন",
  "Leave history": "ছুটির ইতিহাস",
  "Leave type": "ছুটির ধরন",
  "Level": "স্তর",
  "Lifecycle actions are available for admitted or withdrawn students. Current status:": "ভর্তি হওয়া বা প্রত্যাহার করা শিক্ষার্থীর অবস্থা পরিবর্তন করা যাবে। বর্তমান অবস্থা:",
  "Link to institution account (optional)": "প্রতিষ্ঠানের অ্যাকাউন্টের সঙ্গে যুক্ত করুন (ঐচ্ছিক)",
  "Load academic history first to show scholarship records.": "বৃত্তির তথ্য দেখতে আগে শিক্ষাগত ইতিহাস লোড করুন।",
  "Load report": "প্রতিবেদন লোড করুন",
  "Loading EMS account…": "EMS অ্যাকাউন্ট লোড হচ্ছে…",
  "Loading ID-card details…": "পরিচয়পত্রের তথ্য লোড হচ্ছে…",
  "Loading academic records…": "শিক্ষাগত নথি লোড হচ্ছে…",
  "Loading attendance…": "উপস্থিতির তথ্য লোড হচ্ছে…",
  "Loading the selected student's history…": "নির্বাচিত শিক্ষার্থীর ইতিহাস লোড হচ্ছে…",
  "Male": "পুরুষ",
  "Manage fee categories, invoices, verified payments, refunds, and receipts.": "ফির বিভাগ, চালান, যাচাইকৃত পরিশোধ, ফেরত ও রসিদ পরিচালনা করুন।",
  "Manage tenant-specific academic years, sessions, class levels, classes, sections, subjects and assignments. Year and level names remain configurable for this institution's school, college or madrasa structure.": "প্রতিষ্ঠানভিত্তিক শিক্ষাবর্ষ, সেশন, শ্রেণির স্তর, শ্রেণি, শাখা, বিষয় ও নিয়োগ পরিচালনা করুন। স্কুল, কলেজ বা মাদ্রাসার ধরন অনুযায়ী শিক্ষাবর্ষ ও স্তরের নাম নির্ধারণ করা যাবে।",
  "Mark student and employee attendance; review daily and monthly absences.": "শিক্ষার্থী ও কর্মীর উপস্থিতি নথিভুক্ত করুন এবং দৈনিক ও মাসিক অনুপস্থিতি দেখুন।",
  "Marks obtained": "প্রাপ্ত নম্বর",
  "Marks total": "মোট নম্বর",
  "Merit-based": "মেধাভিত্তিক",
  "Method": "পদ্ধতি",
  "Monthly": "মাসিক",
  "My employee profile and leave": "আমার কর্মী প্রোফাইল ও ছুটি",
  "Name": "নাম",
  "Name in Bengali": "বাংলা নাম",
  "Name or student ID": "নাম বা শিক্ষার্থী আইডি",
  "Need-based": "প্রয়োজনভিত্তিক",
  "New admission": "নতুন ভর্তি",
  "New department": "নতুন বিভাগ",
  "New designation": "নতুন পদবি",
  "New due date": "নতুন পরিশোধের তারিখ",
  "New roll": "নতুন রোল",
  "New roll number": "নতুন রোল নম্বর",
  "Next": "পরবর্তী",
  "No absences recorded.": "কোনো অনুপস্থিতি নথিভুক্ত নেই।",
  "No academic decisions recorded.": "কোনো শিক্ষাগত সিদ্ধান্ত নথিভুক্ত নেই।",
  "No active institution": "কোনো সক্রিয় প্রতিষ্ঠান নেই",
  "No admission documents uploaded.": "ভর্তির কোনো নথি আপলোড করা হয়নি।",
  "No assignment": "কোনো নিয়োগ নেই",
  "No attendance records in this range.": "এই সময়সীমায় উপস্থিতির কোনো তথ্য নেই।",
  "No classes match this search.": "এই অনুসন্ধানে কোনো শ্রেণি মেলেনি।",
  "No current enrollments match this report.": "এই প্রতিবেদনে কোনো বর্তমান ভর্তি মেলেনি।",
  "No department": "কোনো বিভাগ নেই",
  "No employee documents uploaded.": "কর্মীর কোনো নথি আপলোড করা হয়নি।",
  "No employees match these filters.": "এই ফিল্টারে কোনো কর্মী মেলেনি।",
  "No enrollment history recorded.": "ভর্তির কোনো ইতিহাস নথিভুক্ত নেই।",
  "No fee assignments yet.": "এখনো কোনো ফি বরাদ্দ নেই।",
  "No fee categories yet.": "এখনো ফির কোনো বিভাগ নেই।",
  "No group": "কোনো গ্রুপ নেই",
  "No guardian record is attached.": "কোনো অভিভাবকের তথ্য যুক্ত নেই।",
  "No invoices have been issued.": "কোনো চালান ইস্যু করা হয়নি।",
  "No leave applications found.": "কোনো ছুটির আবেদন পাওয়া যায়নি।",
  "No level": "কোনো স্তর নেই",
  "No linked account": "কোনো অ্যাকাউন্ট যুক্ত নেই",
  "No matching report records.": "মিলে যাওয়া কোনো প্রতিবেদন নেই।",
  "No payments recorded.": "কোনো পরিশোধ নথিভুক্ত নেই।",
  "No people found for this date and academic selection.": "এই তারিখ ও শিক্ষাগত নির্বাচনে কাউকে পাওয়া যায়নি।",
  "No previous-school records recorded.": "আগের শিক্ষাপ্রতিষ্ঠানের কোনো তথ্য নেই।",
  "No receipts have been issued.": "কোনো রসিদ ইস্যু করা হয়নি।",
  "No refund requests.": "কোনো ফেরতের আবেদন নেই।",
  "No scholarship records.": "বৃত্তির কোনো তথ্য নেই।",
  "No section": "কোনো শাখা নেই",
  "No shift": "কোনো শিফট নেই",
  "No student, institution, or payment records are shown by this foundation page.": "এই ভিত্তি পাতায় শিক্ষার্থী, প্রতিষ্ঠান বা পরিশোধের কোনো তথ্য দেখানো হয় না।",
  "No students match these filters.": "এই ফিল্টারে কোনো শিক্ষার্থী মেলেনি।",
  "No students match this search.": "এই অনুসন্ধানে কোনো শিক্ষার্থী মেলেনি।",
  "Not assessed / manual review": "মূল্যায়ন হয়নি / হাতে পর্যালোচনা",
  "Not marked": "চিহ্নিত নয়",
  "Not specified": "উল্লেখ করা হয়নি",
  "Notes": "নোট",
  "Offered subject": "পাঠ্য বিষয়",
  "Oldest due balances first": "সবচেয়ে পুরোনো বকেয়া আগে",
  "One-off": "এককালীন",
  "One-time late fee (BDT)": "এককালীন বিলম্ব ফি (টাকা)",
  "Only essential student and contact details are included.": "শুধু প্রয়োজনীয় শিক্ষার্থী ও যোগাযোগের তথ্য অন্তর্ভুক্ত।",
  "Open": "খোলা",
  "Open attendance management": "উপস্থিতি ব্যবস্থাপনা খুলুন",
  "Open fees and payments": "ফি ও পরিশোধ খুলুন",
  "Open student academic records": "শিক্ষার্থীর শিক্ষাগত নথি খুলুন",
  "Open student management": "শিক্ষার্থী ব্যবস্থাপনা খুলুন",
  "Open teacher and employee management": "শিক্ষক ও কর্মী ব্যবস্থাপনা খুলুন",
  "Optional": "ঐচ্ছিক",
  "Optional / elective": "ঐচ্ছিক",
  "Other": "অন্যান্য",
  "Other staff": "অন্যান্য কর্মী",
  "Outstanding": "বকেয়া",
  "Overdue": "মেয়াদোত্তীর্ণ",
  "Override amount (BDT)": "নির্ধারিত পরিমাণ (টাকা)",
  "Page": "পৃষ্ঠা",
  "Parental": "অভিভাবক",
  "Part time": "খণ্ডকালীন",
  "Passed": "উত্তীর্ণ",
  "Password": "পাসওয়ার্ড",
  "Payment allocations and reversals": "পরিশোধ বরাদ্দ ও ফেরত",
  "Payment date": "পরিশোধের তারিখ",
  "Payment method": "পরিশোধের মাধ্যম",
  "Payments": "পরিশোধসমূহ",
  "Pending": "অপেক্ষমাণ",
  "Pending review": "পর্যালোচনাধীন",
  "Percentage": "শতাংশ",
  "Period": "সময়কাল",
  "Permanent": "স্থায়ী",
  "Phone": "ফোন",
  "Photo": "ছবি",
  "Photograph": "ছবি",
  "Photograph and admission document (optional)": "ছবি ও ভর্তির নথি (ঐচ্ছিক)",
  "Planned": "পরিকল্পিত",
  "Present": "উপস্থিত",
  "Previous": "পূর্ববর্তী",
  "Previous academic record": "পূর্ববর্তী শিক্ষাগত নথি",
  "Previous class": "পূর্ববর্তী শ্রেণি",
  "Previous institution": "পূর্ববর্তী প্রতিষ্ঠান",
  "Previous institutions": "পূর্ববর্তী প্রতিষ্ঠানসমূহ",
  "Print card": "কার্ড প্রিন্ট করুন",
  "Print report": "প্রতিবেদন প্রিন্ট করুন",
  "Printable student ID card": "প্রিন্টযোগ্য শিক্ষার্থী পরিচয়পত্র",
  "Private employee documents": "ব্যক্তিগত কর্মী নথি",
  "Private files (optional)": "ব্যক্তিগত ফাইল (ঐচ্ছিক)",
  "Promote selected (": "নির্বাচিতদের উত্তীর্ণ করুন (",
  "Promoted": "উত্তীর্ণ",
  "Promotion and repetition decisions": "উত্তীর্ণ ও একই শ্রেণিতে রাখার সিদ্ধান্ত",
  "Promotion, enrollment lifecycle, student history and academic reports.": "উত্তীর্ণকরণ, ভর্তি-অবস্থা, শিক্ষার্থীর ইতিহাস ও শিক্ষাগত প্রতিবেদন।",
  "Promotions": "উত্তীর্ণকরণ",
  "Qualification": "যোগ্যতা",
  "Qualification (optional)": "যোগ্যতা (ঐচ্ছিক)",
  "Qualification institution": "যোগ্যতা প্রদানকারী প্রতিষ্ঠান",
  "Qualifications": "যোগ্যতাসমূহ",
  "Readmission reason": "পুনঃভর্তির কারণ",
  "Readmissions": "পুনঃভর্তি",
  "Readmit student": "শিক্ষার্থীকে পুনঃভর্তি করুন",
  "Reason": "কারণ",
  "Receipt": "রসিদ",
  "Receipt details ·": "রসিদের বিস্তারিত ·",
  "Receipts": "রসিদসমূহ",
  "Record a manual payment": "হাতে পরিশোধ নথিভুক্ত করুন",
  "Record adjustment": "সমন্বয় নথিভুক্ত করুন",
  "Record decision": "সিদ্ধান্ত নথিভুক্ত করুন",
  "Record document": "নথি সংরক্ষণ করুন",
  "Record previous school": "পূর্ববর্তী শিক্ষাপ্রতিষ্ঠানের তথ্য দিন",
  "Record transfer": "স্থানান্তর নথিভুক্ত করুন",
  "Recorded absences (": "নথিভুক্ত অনুপস্থিতি (",
  "Reference": "রেফারেন্স",
  "Refresh": "রিফ্রেশ",
  "Refresh my profile": "আমার প্রোফাইল রিফ্রেশ করুন",
  "Refund requests": "ফেরতের আবেদন",
  "Register employee": "কর্মী নিবন্ধন করুন",
  "Reject": "প্রত্যাখ্যান",
  "Reject admission": "ভর্তির আবেদন প্রত্যাখ্যান করুন",
  "Rejected": "প্রত্যাখ্যাত",
  "Rejection reason": "প্রত্যাখ্যানের কারণ",
  "Relationship": "সম্পর্ক",
  "Remarks": "মন্তব্য",
  "Remove": "সরান",
  "Repeat same class": "একই শ্রেণিতে পুনরাবৃত্তি",
  "Repeated students": "পুনরাবৃত্ত শিক্ষার্থী",
  "Replace photograph": "ছবি পরিবর্তন করুন",
  "Report": "প্রতিবেদন",
  "Report totals and CSV use issue date, academic year, and class filters.": "প্রতিবেদনের মোট ও CSV-তে ইস্যুর তারিখ, শিক্ষাবর্ষ এবং শ্রেণির ফিল্টার ব্যবহৃত হয়।",
  "Reports include attendance records and a paginated list of recorded absences.": "প্রতিবেদনে উপস্থিতির তথ্য এবং পৃষ্ঠা ভাগ করা অনুপস্থিতির তালিকা রয়েছে।",
  "Request a refund": "টাকা ফেরতের আবেদন করুন",
  "Required columns: full_name, gender, date_of_birth, academic_session_id, class_id, roll_number. Use public IDs from the academic setup list for session and class columns.": "আবশ্যক কলাম: full_name, gender, date_of_birth, academic_session_id, class_id, roll_number। সেশন ও শ্রেণির কলামে শিক্ষা সেটআপের প্রকাশ্য আইডি ব্যবহার করুন।",
  "Requirement": "প্রয়োজনীয়তা",
  "Resigned": "পদত্যাগ করেছেন",
  "Result": "ফলাফল",
  "Return to student management": "শিক্ষার্থী ব্যবস্থাপনায় ফিরুন",
  "Role:": "ভূমিকা:",
  "Roll": "রোল",
  "Roll number": "রোল নম্বর",
  "Row": "সারি",
  "Run report": "প্রতিবেদন তৈরি করুন",
  "Save assignment": "বরাদ্দ সংরক্ষণ করুন",
  "Save class subject": "শ্রেণির বিষয় সংরক্ষণ করুন",
  "Save previous-school record": "পূর্ববর্তী শিক্ষাপ্রতিষ্ঠানের তথ্য সংরক্ষণ করুন",
  "Save profile changes": "প্রোফাইলের পরিবর্তন সংরক্ষণ করুন",
  "Save teaching assignments": "পাঠদানের নিয়োগ সংরক্ষণ করুন",
  "Saving or loading records…": "তথ্য সংরক্ষণ বা লোড হচ্ছে…",
  "Scholarship and financial aid": "বৃত্তি ও আর্থিক সহায়তা",
  "Scholarship history": "বৃত্তির ইতিহাস",
  "Scholarship name": "বৃত্তির নাম",
  "Scholarships": "বৃত্তিসমূহ",
  "Search": "অনুসন্ধান",
  "Search and filter academic classes": "শিক্ষাগত শ্রেণি খুঁজুন ও ফিল্টার করুন",
  "Search and paginate institution-scoped student records.": "প্রতিষ্ঠানভিত্তিক শিক্ষার্থীর তথ্য খুঁজুন ও পৃষ্ঠা ভাগ করে দেখুন।",
  "Search classes": "শ্রেণি অনুসন্ধান",
  "Section": "শাখা",
  "Section (optional)": "শাখা (ঐচ্ছিক)",
  "Section capacity": "শাখার ধারণক্ষমতা",
  "Sections": "শাখাসমূহ",
  "Select": "নির্বাচন",
  "Select a class": "একটি শ্রেণি নির্বাচন করুন",
  "Select a session": "একটি সেশন নির্বাচন করুন",
  "Select a student": "একজন শিক্ষার্থী নির্বাচন করুন",
  "Select academic year": "শিক্ষাবর্ষ নির্বাচন করুন",
  "Select admitted students from the current search page. The API commits all promotions together or rolls all of them back.": "বর্তমান অনুসন্ধান পৃষ্ঠা থেকে ভর্তি হওয়া শিক্ষার্থী নির্বাচন করুন। API সব উত্তীর্ণকরণ একসঙ্গে সম্পন্ন করবে, অন্যথায় সব বাতিল করবে।",
  "Select category": "বিভাগ নির্বাচন করুন",
  "Select class": "শ্রেণি নির্বাচন করুন",
  "Select class level": "শ্রেণির স্তর নির্বাচন করুন",
  "Select department": "বিভাগ নির্বাচন করুন",
  "Select group": "গ্রুপ নির্বাচন করুন",
  "Select institution": "প্রতিষ্ঠান নির্বাচন করুন",
  "Select invoice": "চালান নির্বাচন করুন",
  "Select payment": "পরিশোধ নির্বাচন করুন",
  "Select session": "সেশন নির্বাচন করুন",
  "Select shift": "শিফট নির্বাচন করুন",
  "Select student": "শিক্ষার্থী নির্বাচন করুন",
  "Select subject": "বিষয় নির্বাচন করুন",
  "Service readiness": "সেবার প্রস্তুতি",
  "Session": "সেশন",
  "Settled": "পরিশোধিত",
  "Shift": "শিফট",
  "Shift status": "শিফটের অবস্থা",
  "Sick": "অসুস্থতাজনিত",
  "Sign in through student management to access this institution workspace.": "এই প্রতিষ্ঠানের কর্মক্ষেত্রে যেতে শিক্ষার্থী ব্যবস্থাপনার মাধ্যমে সাইন ইন করুন।",
  "Sign in with an institution administrator or accountant account.": "প্রতিষ্ঠান প্রশাসক বা হিসাবরক্ষকের অ্যাকাউন্ট দিয়ে সাইন ইন করুন।",
  "Sign in with an institution administrator or staff account.": "প্রতিষ্ঠান প্রশাসক বা কর্মীর অ্যাকাউন্ট দিয়ে সাইন ইন করুন।",
  "Sign in with an institution administrator or teacher account.": "প্রতিষ্ঠান প্রশাসক বা শিক্ষকের অ্যাকাউন্ট দিয়ে সাইন ইন করুন।",
  "Sign in with your institution administrator account to continue.": "চালিয়ে যেতে প্রতিষ্ঠানের প্রশাসক অ্যাকাউন্ট দিয়ে সাইন ইন করুন।",
  "Sign out": "সাইন আউট",
  "Staff": "কর্মী",
  "Staff records, employment history, teaching assignments and leave workflows.": "কর্মীর তথ্য, চাকরির ইতিহাস, পাঠদানের নিয়োগ ও ছুটির কার্যক্রম।",
  "Starting roll number": "শুরুর রোল নম্বর",
  "Starts": "শুরু",
  "Starts on": "শুরু হবে",
  "Status": "অবস্থা",
  "Status / action": "অবস্থা / কার্যক্রম",
  "Status changes": "অবস্থার পরিবর্তন",
  "Status history": "অবস্থার ইতিহাস",
  "Student": "শিক্ষার্থী",
  "Student ID": "শিক্ষার্থী আইডি",
  "Student ID (leave blank to generate)": "শিক্ষার্থী আইডি (তৈরি করতে ফাঁকা রাখুন)",
  "Student email": "শিক্ষার্থীর ইমেইল",
  "Student management": "শিক্ষার্থী ব্যবস্থাপনা",
  "Student name": "শিক্ষার্থীর নাম",
  "Student name or ID": "শিক্ষার্থীর নাম বা আইডি",
  "Student phone": "শিক্ষার্থীর ফোন",
  "Student profile": "শিক্ষার্থীর প্রোফাইল",
  "Student register": "শিক্ষার্থী তালিকা",
  "Students": "শিক্ষার্থীরা",
  "Subject": "বিষয়",
  "Submit for approval": "অনুমোদনের জন্য জমা দিন",
  "Submit for verification": "যাচাইয়ের জন্য জমা দিন",
  "Submit leave application": "ছুটির আবেদন জমা দিন",
  "Submit refund request": "ফেরতের আবেদন জমা দিন",
  "Target": "লক্ষ্য",
  "Target academic session": "লক্ষ্য শিক্ষাবর্ষের সেশন",
  "Target class": "লক্ষ্য শ্রেণি",
  "Target section": "লক্ষ্য শাখা",
  "Target session": "লক্ষ্য সেশন",
  "Teacher": "শিক্ষক",
  "Teacher and employee management": "শিক্ষক ও কর্মী ব্যবস্থাপনা",
  "Teachers and employees": "শিক্ষক ও কর্মীরা",
  "Teaching assignments": "পাঠদানের নিয়োগ",
  "Temporary": "অস্থায়ী",
  "Terminated": "চাকরিচ্যুত",
  "This account does not currently have an active institution membership.": "এই অ্যাকাউন্টের বর্তমানে কোনো সক্রিয় প্রতিষ্ঠান-সদস্যপদ নেই।",
  "This account does not have an active institution membership.": "এই অ্যাকাউন্টে সক্রিয় প্রতিষ্ঠান-সদস্যপদ নেই।",
  "This month": "এই মাস",
  "This page provides institution-wide attendance entry and reports for institution administrators and teachers.": "এই পাতায় প্রতিষ্ঠান প্রশাসক ও শিক্ষকদের জন্য প্রতিষ্ঠানের উপস্থিতি নথিভুক্ত ও প্রতিবেদন দেখার সুবিধা রয়েছে।",
  "This status page reports live API and infrastructure readiness. It is not an institution dashboard.": "এই অবস্থা পাতায় API ও অবকাঠামোর প্রস্তুতি দেখানো হয়। এটি প্রতিষ্ঠানের ড্যাশবোর্ড নয়।",
  "To": "শেষ",
  "Today": "আজ",
  "Total": "মোট",
  "Transfer class or section": "শ্রেণি বা শাখা স্থানান্তর",
  "Transfer history is retained; choose a different target placement and record the reason.": "স্থানান্তরের ইতিহাস সংরক্ষিত থাকবে; ভিন্ন লক্ষ্য অবস্থান নির্বাচন করে কারণ লিখুন।",
  "Transfer reason": "স্থানান্তরের কারণ",
  "Transfer to another academic placement": "অন্য শিক্ষাগত অবস্থানে স্থানান্তর",
  "Type": "ধরন",
  "Unpaid": "অপরিশোধিত",
  "Update academic session": "শিক্ষাবর্ষের সেশন হালনাগাদ",
  "Update academic year": "শিক্ষাবর্ষ হালনাগাদ",
  "Update class capacity": "শ্রেণির ধারণক্ষমতা হালনাগাদ",
  "Update class level": "শ্রেণির স্তর হালনাগাদ",
  "Update department": "বিভাগ হালনাগাদ",
  "Update group": "গ্রুপ হালনাগাদ",
  "Update section capacity": "শাখার ধারণক্ষমতা হালনাগাদ",
  "Update session": "সেশন হালনাগাদ",
  "Update shift": "শিফট হালনাগাদ",
  "Update subject": "বিষয় হালনাগাদ",
  "Update year": "শিক্ষাবর্ষ হালনাগাদ",
  "Upload document": "নথি আপলোড",
  "Upload photo": "ছবি আপলোড",
  "Value": "মান",
  "Value type": "মানের ধরন",
  "Verified payment": "যাচাইকৃত পরিশোধ",
  "Verify": "যাচাই করুন",
  "View": "দেখুন",
  "Waiver": "মওকুফ",
  "Withdraw student": "শিক্ষার্থী প্রত্যাহার করুন",
  "Withdrawal reason": "প্রত্যাহারের কারণ",
  "Withdrawals": "প্রত্যাহার",
  "Withdrawn": "প্রত্যাহৃত",
  "Year": "বছর",
  "Year / session": "বছর / সেশন",
  "Year completed": "সমাপ্তির বছর",
  "Your account is not linked to an employee profile yet.": "আপনার অ্যাকাউন্ট এখনো কোনো কর্মী প্রোফাইলের সঙ্গে যুক্ত নয়।",
  "Your institution registration is awaiting platform approval. You can sign in again later to check its status.": "আপনার প্রতিষ্ঠানের নিবন্ধন প্ল্যাটফর্মের অনুমোদনের অপেক্ষায়। অবস্থা দেখতে পরে আবার সাইন ইন করুন।",
  "Your institution role does not currently have access to employee management.": "আপনার প্রতিষ্ঠানের ভূমিকার বর্তমানে কর্মী ব্যবস্থাপনায় প্রবেশাধিকার নেই।",
  "active enrollment(s) ·": "সক্রিয় ভর্তি ·",
  "assignment(s)": "টি বরাদ্দ",
  "category(s)": "টি বিভাগ",
  "effective date": "কার্যকর তারিখ",
  "imported,": "আমদানি হয়েছে,",
  "invoice(s)": "টি চালান",
  "of": "এর মধ্যে",
  "pending admission(s)": "টি ভর্তি অপেক্ষমাণ",
  "person(s) · unmarked rows are not submitted.": "জন · চিহ্নিত না করা সারি জমা হয়নি।",
  "record(s)": "টি রেকর্ড",
  "record(s) · select a row to view the full profile.": "টি রেকর্ড · সম্পূর্ণ প্রোফাইল দেখতে সারি নির্বাচন করুন।",
  "record(s) · select an employee number for profile and actions.": "টি রেকর্ড · প্রোফাইল ও কার্যক্রমের জন্য কর্মী নম্বর নির্বাচন করুন।",
  "row(s) need correction.": "টি সারি সংশোধন প্রয়োজন।",
  "to": "থেকে",
  "· Roll": "· রোল",
  "· from": "· থেকে",
  "· legacy text": "· পুরোনো লেখা",
  "active": "সক্রিয়",
  "admitted": "ভর্তি হয়েছে",
  "approved": "অনুমোদিত",
  "absent": "অনুপস্থিত",
  "closed": "বন্ধ",
  "contract": "চুক্তিভিত্তিক",
  "female": "নারী",
  "failed": "অনুত্তীর্ণ",
  "inactive": "নিষ্ক্রিয়",
  "late": "দেরি",
  "male": "পুরুষ",
  "monthly": "মাসিক",
  "not_assessed": "মূল্যায়ন করা হয়নি",
  "one_off": "এককালীন",
  "annual": "বার্ষিক",
  "bank_transfer": "ব্যাংক ট্রান্সফার",
  "cash": "নগদ",
  "casual": "নৈমিত্তিক",
  "compulsory": "আবশ্যিক",
  "elective": "ঐচ্ছিক",
  "fixed_amount": "নির্দিষ্ট পরিমাণ",
  "full_time": "পূর্ণকালীন",
  "maternity": "প্রসূতি",
  "mobile_money": "মোবাইল ব্যাংকিং",
  "new": "নতুন",
  "part_time": "খণ্ডকালীন",
  "percentage": "শতাংশ",
  "sick": "অসুস্থতাজনিত",
  "other": "অন্যান্য",
  "paid": "পরিশোধিত",
  "partially_paid": "আংশিক পরিশোধিত",
  "passed": "উত্তীর্ণ",
  "pending": "অপেক্ষমাণ",
  "present": "উপস্থিত",
  "promoted": "উত্তীর্ণ",
  "rejected": "প্রত্যাখ্যাত",
  "repeated": "একই শ্রেণিতে পুনরাবৃত্ত",
  "staff": "কর্মী",
  "teacher": "শিক্ষক",
  "unpaid": "অপরিশোধিত",
  "withdrawn": "প্রত্যাহৃত",
  "Academic decision recorded; both enrollment records remain in history.": "শিক্ষাগত সিদ্ধান্ত নথিভুক্ত হয়েছে; উভয় ভর্তির তথ্য ইতিহাসে সংরক্ষিত আছে।",
  "Academic department saved.": "শিক্ষা বিভাগ সংরক্ষিত হয়েছে।",
  "Academic record updated.": "শিক্ষাগত নথি হালনাগাদ হয়েছে।",
  "Academic section saved.": "শ্রেণি-শাখা সংরক্ষিত হয়েছে।",
  "Academic session updated.": "শিক্ষাবর্ষের সেশন হালনাগাদ হয়েছে।",
  "Academic structure saved.": "শিক্ষা কাঠামো সংরক্ষিত হয়েছে।",
  "Academic subject saved.": "শিক্ষা বিষয় সংরক্ষিত হয়েছে।",
  "Academic transfer recorded; the previous enrollment remains in history.": "শিক্ষাগত স্থানান্তর নথিভুক্ত হয়েছে; আগের ভর্তির তথ্য ইতিহাসে সংরক্ষিত আছে।",
  "Academic year saved.": "শিক্ষাবর্ষ সংরক্ষিত হয়েছে।",
  "Bulk promotion only accepts admitted students with an active enrollment.": "একাধিক শিক্ষার্থী উত্তীর্ণ করার ক্ষেত্রে শুধু সক্রিয় ভর্তিসহ ভর্তি হওয়া শিক্ষার্থীদের গ্রহণ করা হয়।",
  "Class level saved.": "শ্রেণির স্তর সংরক্ষিত হয়েছে।",
  "Class capacity updated.": "শ্রেণির ধারণক্ষমতা হালনাগাদ হয়েছে।",
  "Class updated.": "শ্রেণি হালনাগাদ হয়েছে।",
  "No active enrollment": "সক্রিয় ভর্তি নেই",
  "Sign-in failed.": "সাইন ইন ব্যর্থ হয়েছে।",
  "Logout failed.": "সাইন আউট ব্যর্থ হয়েছে।",
  "Sign out failed.": "সাইন আউট ব্যর্থ হয়েছে।",
  "Student export failed.": "শিক্ষার্থী রপ্তানি ব্যর্থ হয়েছে।",
  "New": "নতুন",
  "No phone": "ফোন নম্বর নেই",
  "Primary": "প্রধান",
  "Category amount": "বিভাগের পরিমাণ",
  "Year not recorded": "বছর নথিভুক্ত নেই",
  "Requires passed result review": "উত্তীর্ণ ফল যাচাই প্রয়োজন",
  "Result unavailable": "ফলাফল পাওয়া যায়নি",
  "No expiry": "মেয়াদ শেষের তারিখ নেই",
  "Loading…": "লোড হচ্ছে…",
  "Class teacher assigned.": "শ্রেণিশিক্ষক নিয়োগ করা হয়েছে।",
  "Department updated.": "বিভাগ হালনাগাদ হয়েছে।",
  "Employee profile updated.": "কর্মীর প্রোফাইল হালনাগাদ হয়েছে।",
  "Enter the guardian relationship when adding a guardian.": "অভিভাবক যোগ করার সময় সম্পর্ক উল্লেখ করুন।",
  "Fee assignment created.": "ফি বরাদ্দ তৈরি হয়েছে।",
  "Fee category created.": "ফির বিভাগ তৈরি হয়েছে।",
  "Fee category updated.": "ফির বিভাগ হালনাগাদ হয়েছে।",
  "For a teaching assignment, select an academic session, class and subject.": "পাঠদানের দায়িত্বের জন্য শিক্ষাবর্ষের সেশন, শ্রেণি ও বিষয় নির্বাচন করুন।",
  "Leave application submitted.": "ছুটির আবেদন জমা হয়েছে।",
  "Payment rejected with an audit reason.": "নিরীক্ষা-কারণসহ পরিশোধ প্রত্যাখ্যান করা হয়েছে।",
  "Payment submitted for independent verification.": "স্বতন্ত্র যাচাইয়ের জন্য পরিশোধ জমা হয়েছে।",
  "Payment verified and receipt issued.": "পরিশোধ যাচাই হয়েছে এবং রসিদ ইস্যু করা হয়েছে।",
  "Previous-school record saved.": "আগের শিক্ষাপ্রতিষ্ঠানের তথ্য সংরক্ষিত হয়েছে।",
  "Provide both marks values and ensure obtained marks do not exceed the total.": "প্রাপ্ত নম্বর ও পূর্ণমান উভয়ই দিন এবং প্রাপ্ত নম্বর যেন পূর্ণমানের বেশি না হয় তা নিশ্চিত করুন।",
  "Readmission completed; withdrawal and enrollment history remain available.": "পুনঃভর্তি সম্পন্ন হয়েছে; প্রত্যাহার ও ভর্তির ইতিহাস সংরক্ষিত আছে।",
  "Record the failed subject and assessment before submitting a failed result.": "অনুত্তীর্ণ ফল জমা দেওয়ার আগে অনুত্তীর্ণ বিষয় ও মূল্যায়ন লিখুন।",
  "Record the decision reason:": "সিদ্ধান্তের কারণ লিখুন:",
  "Reason for rejection": "প্রত্যাখ্যানের কারণ",
  "Refund approved and invoice allocations reversed.": "ফেরত অনুমোদিত হয়েছে এবং চালানের বরাদ্দ সমন্বয় করা হয়েছে।",
  "Refund request rejected with an audit reason.": "নিরীক্ষা-কারণসহ ফেরতের আবেদন প্রত্যাখ্যান করা হয়েছে।",
  "Refund request submitted for independent approval.": "স্বতন্ত্র অনুমোদনের জন্য ফেরতের আবেদন জমা হয়েছে।",
  "Select an attendance status for at least one person before saving.": "সংরক্ষণের আগে অন্তত একজনের উপস্থিতির অবস্থা নির্বাচন করুন।",
  "Scholarship submitted for approval. It has not been applied to fees.": "বৃত্তি অনুমোদনের জন্য জমা হয়েছে। এটি ফি-তে প্রয়োগ করা হয়নি।",
  "Signed in successfully.": "সফলভাবে সাইন ইন হয়েছে।",
  "Student profile updated.": "শিক্ষার্থীর প্রোফাইল হালনাগাদ হয়েছে।",
  "Section capacity updated.": "শাখার ধারণক্ষমতা হালনাগাদ হয়েছে।",
  "Section updated.": "শাখা হালনাগাদ হয়েছে।",
  "Subject updated.": "বিষয় হালনাগাদ হয়েছে।",
  "Subject assigned to the class and academic session.": "শ্রেণি ও শিক্ষাবর্ষের সেশনে বিষয় বরাদ্দ করা হয়েছে।",
  "Teaching assignments saved.": "পাঠদানের দায়িত্ব সংরক্ষিত হয়েছে।",
  "Transfer completed; the former enrollment was retained.": "স্থানান্তর সম্পন্ন হয়েছে; আগের ভর্তির তথ্য সংরক্ষিত আছে।",
  "Why is this payment being rejected?": "কেন এই পরিশোধ প্রত্যাখ্যান করা হচ্ছে?",
  "Why is this refund being rejected?": "কেন এই ফেরত প্রত্যাখ্যান করা হচ্ছে?",
  "Why is this invoice adjustment being rejected?": "কেন এই চালান সমন্বয় প্রত্যাখ্যান করা হচ্ছে?",
  "Withdrawal recorded; historical records were preserved.": "প্রত্যাহার নথিভুক্ত হয়েছে; পূর্ববর্তী তথ্য সংরক্ষিত হয়েছে।",
  "Choose a CSV file to import.": "আমদানির জন্য একটি CSV ফাইল নির্বাচন করুন।",
  "Enter a positive starting roll number.": "একটি ধনাত্মক প্রারম্ভিক রোল নম্বর লিখুন।",
  "Invoice adjustment submitted for independent review.": "স্বতন্ত্র পর্যালোচনার জন্য চালান সমন্বয় জমা হয়েছে।",
  "Scholarship": "বৃত্তি",
  "Student import failed.": "শিক্ষার্থী আমদানি ব্যর্থ হয়েছে।",
} as const;

export type TranslationKey = keyof typeof bengali;

type LocaleContextValue = {
  locale: Locale;
  setLocale: (locale: Locale) => void;
  t: (key: TranslationKey) => string;
  translateMessage: (message: string) => string;
  formatNumber: (value: number, options?: Intl.NumberFormatOptions) => string;
  formatMoney: (minorUnits: number) => string;
  formatDate: (value: string | null | undefined) => string;
};

const LocaleContext = createContext<LocaleContextValue | null>(null);

function normalizeText(value: string): string {
  return value.replace(/\s+/g, " ").trim();
}

function formatLocaleDate(value: string | null | undefined, locale: Locale): string {
  if (!value) return "—";
  const dateOnly = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
  const date = dateOnly
    ? new Date(Date.UTC(Number(dateOnly[1]), Number(dateOnly[2]) - 1, Number(dateOnly[3])))
    : new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat(locale === "bn" ? "bn-BD" : "en-BD", {
    dateStyle: "medium",
    timeZone: "UTC",
  }).format(date);
}

export function LocaleProvider({
  initialLocale,
  children,
}: {
  initialLocale: Locale;
  children: ReactNode;
}) {
  const [locale, setCurrentLocale] = useState<Locale>(initialLocale);
  const setLocale = useCallback((nextLocale: Locale) => {
    setCurrentLocale(nextLocale);
    document.documentElement.lang = nextLocale;
    document.cookie = `ems_locale=${nextLocale}; Path=/; Max-Age=31536000; SameSite=Lax${location.protocol === "https:" ? "; Secure" : ""}`;
  }, []);
  const t = useCallback((key: TranslationKey) => {
    return locale === "bn" ? bengali[key] : key;
  }, [locale]);
  const translateMessage = useCallback((message: string) => {
    if (locale !== "bn") return message;
    const normalized = normalizeText(message);
    if (Object.prototype.hasOwnProperty.call(bengali, normalized)) {
      return bengali[normalized as TranslationKey];
    }

    const savedAttendance = /^Saved attendance for (\d+) record\(s\)\.$/.exec(normalized);
    if (savedAttendance) {
      return `${new Intl.NumberFormat("bn-BD").format(Number(savedAttendance[1]))}টি উপস্থিতির তথ্য সংরক্ষিত হয়েছে।`;
    }
    const importedStudents = /^(\d+) student admission\(s\) imported\.$/.exec(normalized);
    if (importedStudents) {
      return `${new Intl.NumberFormat("bn-BD").format(Number(importedStudents[1]))}টি শিক্ষার্থীর ভর্তি আমদানি হয়েছে।`;
    }
    const promotedStudents = /^(\d+) student\(s\) promoted successfully\.$/.exec(normalized);
    if (promotedStudents) {
      return `${new Intl.NumberFormat("bn-BD").format(Number(promotedStudents[1]))} জন শিক্ষার্থীকে সফলভাবে উত্তীর্ণ করা হয়েছে।`;
    }
    const bulkPromotionConfirmation = /^Promote (\d+) student\(s\) as one all-or-nothing operation\?$/.exec(normalized);
    if (bulkPromotionConfirmation) {
      return `একটি সম্পূর্ণ-অথবা-কোনোটিই নয় এমন কার্যক্রমে ${new Intl.NumberFormat("bn-BD").format(Number(bulkPromotionConfirmation[1]))} জন শিক্ষার্থীকে উত্তীর্ণ করবেন?`;
    }
    const bulkAssignments = /^Bulk fee assignments created: (\d+)\.$/.exec(normalized);
    if (bulkAssignments) {
      return `একাধিক ফি বরাদ্দ তৈরি হয়েছে: ${new Intl.NumberFormat("bn-BD").format(Number(bulkAssignments[1]))}।`;
    }
    const generatedInvoices = /^Invoices created: (\d+); already issued: (\d+)\.$/.exec(normalized);
    if (generatedInvoices) {
      return `চালান তৈরি হয়েছে: ${new Intl.NumberFormat("bn-BD").format(Number(generatedInvoices[1]))}; আগে ইস্যু হয়েছে: ${new Intl.NumberFormat("bn-BD").format(Number(generatedInvoices[2]))}।`;
    }
    const accountantAccess = /^Accountant access assigned to (.+)\.$/.exec(normalized);
    if (accountantAccess) return `হিসাবরক্ষকের প্রবেশাধিকার ${accountantAccess[1]}-কে দেওয়া হয়েছে।`;
    const submittedAdmission = /^Admission submitted for (.+) \(([^)]+)\)\.$/.exec(normalized);
    if (submittedAdmission) return `${submittedAdmission[1]}-এর ভর্তি আবেদন জমা হয়েছে (${submittedAdmission[2]})।`;
    const savedAdmissionWithUploadError = /^Admission (.+) was saved, but an upload failed: (.+)$/.exec(normalized);
    if (savedAdmissionWithUploadError) {
      return `ভর্তি ${savedAdmissionWithUploadError[1]} সংরক্ষিত হয়েছে, তবে একটি ফাইল আপলোড হয়নি: ${savedAdmissionWithUploadError[2]}`;
    }
    const registeredEmployee = /^(.+) \(([^)]+)\) registered\.$/.exec(normalized);
    if (registeredEmployee) return `${registeredEmployee[1]} নিবন্ধিত হয়েছেন (${registeredEmployee[2]})।`;
    const employeeUploadError = /^Employee (.+) was registered, but a file upload failed: (.+)$/.exec(normalized);
    if (employeeUploadError) {
      return `কর্মী ${employeeUploadError[1]} নিবন্ধিত হয়েছেন, তবে একটি ফাইল আপলোড হয়নি: ${employeeUploadError[2]}`;
    }
    const leaveDecision = /^Leave application (approved|rejected)\.$/.exec(normalized);
    if (leaveDecision) {
      return leaveDecision[1] === "approved" ? "ছুটির আবেদন অনুমোদিত হয়েছে।" : "ছুটির আবেদন প্রত্যাখ্যাত হয়েছে।";
    }
    const completedStudentAction = /^Student (.+) completed\.$/.exec(normalized);
    if (completedStudentAction) {
      const actions: Record<string, string> = {
        approve: "ভর্তি অনুমোদন",
        reject: "ভর্তি প্রত্যাখ্যান",
        withdraw: "শিক্ষার্থী প্রত্যাহার",
      };
      return `শিক্ষার্থীর ${actions[completedStudentAction[1]] ?? completedStudentAction[1]} কার্যক্রম সম্পন্ন হয়েছে।`;
    }
    const employeeAction = /^Employee (transfer|resign|terminate) recorded\.$/.exec(normalized);
    if (employeeAction) {
      const actions: Record<string, string> = {
        transfer: "কর্মস্থল পরিবর্তন",
        resign: "পদত্যাগ",
        terminate: "চাকরির অবসান",
      };
      return `কর্মীর ${actions[employeeAction[1]]} নথিভুক্ত হয়েছে।`;
    }
    const employeeActionFailure = /^Employee (transfer|resign|terminate) failed\.$/.exec(normalized);
    if (employeeActionFailure) {
      const actions: Record<string, string> = {
        transfer: "কর্মস্থল পরিবর্তন",
        resign: "পদত্যাগ",
        terminate: "চাকরির অবসান",
      };
      return `কর্মীর ${actions[employeeActionFailure[1]]} ব্যর্থ হয়েছে।`;
    }
    const studentActionFailure = /^Student (approve|reject|withdraw) failed\.$/.exec(normalized);
    if (studentActionFailure) {
      const actions: Record<string, string> = {
        approve: "ভর্তি অনুমোদন",
        reject: "ভর্তি প্রত্যাখ্যান",
        withdraw: "শিক্ষার্থী প্রত্যাহার",
      };
      return `শিক্ষার্থীর ${actions[studentActionFailure[1]]} ব্যর্থ হয়েছে।`;
    }
    const leaveActionFailure = /^Leave (approve|reject) failed\.$/.exec(normalized);
    if (leaveActionFailure) {
      return leaveActionFailure[1] === "approve" ? "ছুটির আবেদন অনুমোদন ব্যর্থ হয়েছে।" : "ছুটির আবেদন প্রত্যাখ্যান ব্যর্থ হয়েছে।";
    }
    const academicDecisionConfirmation = /^Record (promoted|repeated) for (.+)\?$/.exec(normalized);
    if (academicDecisionConfirmation) {
      const decision = academicDecisionConfirmation[1] === "promoted" ? "উত্তীর্ণের সিদ্ধান্ত" : "একই শ্রেণিতে রাখার সিদ্ধান্ত";
      return `${academicDecisionConfirmation[2]}-এর জন্য ${decision} নথিভুক্ত করবেন?`;
    }
    const studentTransferConfirmation = /^Transfer (.+) to the selected class\?$/.exec(normalized);
    if (studentTransferConfirmation) return `${studentTransferConfirmation[1]}-কে নির্বাচিত শ্রেণিতে স্থানান্তর করবেন?`;
    const studentWithdrawalConfirmation = /^Withdraw (.+)\? This will close the active enrollment\.$/.exec(normalized);
    if (studentWithdrawalConfirmation) return `${studentWithdrawalConfirmation[1]}-কে প্রত্যাহার করবেন? এতে সক্রিয় ভর্তি বন্ধ হবে।`;
    const studentReadmissionConfirmation = /^Readmit (.+)\?$/.exec(normalized);
    if (studentReadmissionConfirmation) return `${studentReadmissionConfirmation[1]}-কে পুনঃভর্তি করবেন?`;
    const scholarshipConfirmation = /^(Approve|Reject|অনুমোদন করুন|প্রত্যাখ্যান করুন) (.+)\?$/.exec(normalized);
    if (scholarshipConfirmation) {
      const action = ["Approve", "অনুমোদন করুন"].includes(scholarshipConfirmation[1]) ? "অনুমোদন" : "প্রত্যাখ্যান";
      return `${scholarshipConfirmation[2]} বৃত্তি ${action} করবেন?`;
    }
    const scholarshipDecision = /^Scholarship (approved|rejected)\.$/.exec(normalized);
    if (scholarshipDecision) {
      return scholarshipDecision[1] === "approved" ? "বৃত্তি অনুমোদিত হয়েছে।" : "বৃত্তি প্রত্যাখ্যাত হয়েছে।";
    }
    const fileSelection = /^Choose a (photo|document) file before uploading\.$/.exec(normalized);
    if (fileSelection) {
      return `আপলোডের আগে একটি ${fileSelection[1] === "photo" ? "ছবি" : "নথি"} ফাইল নির্বাচন করুন।`;
    }
    const uploadedFile = /^(Photograph|Document) uploaded (?:privately|to private storage)\.$/.exec(normalized);
    if (uploadedFile) {
      return `${uploadedFile[1] === "Photograph" ? "ছবি" : "নথি"} ব্যক্তিগতভাবে আপলোড হয়েছে।`;
    }
    return message;
  }, [locale]);
  const formatNumber = useCallback((value: number, options?: Intl.NumberFormatOptions) => {
    return new Intl.NumberFormat(locale === "bn" ? "bn-BD" : "en-BD", options).format(value);
  }, [locale]);
  const formatMoney = useCallback((minorUnits: number) => {
    if (locale === "bn") {
      return `${new Intl.NumberFormat("bn-BD", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
      }).format(minorUnits / 100)} টাকা`;
    }
    return new Intl.NumberFormat("en-BD", {
      style: "currency",
      currency: "BDT",
    }).format(minorUnits / 100);
  }, [locale]);
  const formatDate = useCallback((value: string | null | undefined) => {
    return formatLocaleDate(value, locale);
  }, [locale]);
  const value = useMemo(() => ({
    locale,
    setLocale,
    t,
    translateMessage,
    formatNumber,
    formatMoney,
    formatDate,
  }), [locale, setLocale, t, translateMessage, formatNumber, formatMoney, formatDate]);

  return <LocaleContext.Provider value={value}>{children}</LocaleContext.Provider>;
}

export function useLocale(): LocaleContextValue {
  const context = useContext(LocaleContext);
  if (!context) throw new Error("useLocale must be used inside LocaleProvider.");
  return context;
}


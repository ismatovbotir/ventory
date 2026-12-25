<?php

/*
| Owner's guide (/help). Every language has the same sections in the same
| order (checked by tests/Feature/GuideTest). Labels in <b> match the screens.
*/

return [
    'title' => 'Owner’s guide',
    'intro' => 'How to set up your company in Ventory and work in the owner’s cabinet. Read it from top to bottom the first time.',
    'sections' => [
        'start' => [
            'title' => '1. Getting started',
            'steps' => [
                'Open the Ventory site and press <b>Register</b>.',
                'Choose your language. Every company manages its own equipment and can also sell, answer tenders and sign service agreements in <b>Sales and service</b>.',
                'Enter your name, email and a password of at least 8 characters. You become the <b>owner</b> of the company account.',
                'After signing up you land on the <b>Company profile</b> page.',
            ],
            'tip' => 'The email and password are what you will use to sign in, on the web and in the mobile app.',
        ],
        'profile' => [
            'title' => '2. Fill in the company profile',
            'steps' => [
                '<b>Company name</b>: the official name, for example “SavdoMart MChJ”.',
                '<b>INN (STIR)</b>: 9 digits. A sole trader can enter a 14-digit PINFL. <b>Hide my company from other companies</b>: tick it if other companies should not find you on <b>Companies</b>. Nobody sees your devices either way. Retail chains never see each other there.',
                '<b>Contact phone</b> is required. Brand and contact email are optional. Choose the <b>Country</b>, the <b>Region</b> and then the <b>City</b>: your central warehouse is created there after approval. In <b>District</b> you can also write the street and building; the <b>Address</b> fills itself in.',
                '<b>Latitude</b> and <b>Longitude</b> are optional: they put your office on the map.',
                'Press <b>Send for review</b>.',
            ],
            'tip' => 'To get coordinates, open Google Maps or Yandex Maps, right-click (or long-press on a phone) your building and copy the two numbers, for example 41.311081 and 69.240562.',
        ],
        'approval' => [
            'title' => '3. Approval',
            'steps' => [
                'The Ventory team checks every new company. The status is shown at the top of the <b>Company profile</b> page.',
                '<b>Draft</b>: the profile has not been sent yet.',
                '<b>Pending approval</b>: we are checking it. You can still correct the details and press <b>Save</b>.',
                '<b>Active</b>: approved. The whole panel opens.',
                '<b>Rejected</b>: something is wrong. Check the details, correct them and press <b>Send for review</b> again.',
            ],
            'tip' => 'Until the company is active, only the profile page and this guide are available. This protects every client from fake companies.',
        ],
        'panel' => [
            'title' => '4. Your panel',
            'steps' => [
                'The <b>Dashboard</b> starts with <b>Needs attention</b>: overdue tests, faulty devices, low stock, sales and tenders that wait for your answer. Press a line to open the page where you deal with it. The number cards open the matching list of devices.',
                'The search box on top finds things from any page: type a serial or inventory number to open the device, a document number such as RC-000012 to open the document, or a name to list models, consumables, locations and employees. While you type it also offers the menu pages. Press <b>/</b> to put the cursor there.',
                'Menu items shown faded are <b>Coming soon</b>: they open as Ventory grows.',
                'You can change the company details at any time in <b>Company profile</b>. Add your <b>Logo</b> there (PNG or JPG): it is made small and shown on your documents and offers. After approval, changes are saved straight away. On the same page, <b>Telegram messages</b> sets who gets which message: the owner (default), the team group or the responsible staff. Everyone first presses <b>Connect Telegram</b> there.',
            ],
            'tip' => null,
        ],
        'team' => [
            'title' => '5. Your team',
            'steps' => [
                'Open <b>Users and roles</b>. The owner and administrators see this page.',
                'In <b>Add team member</b> enter the name, email, phone (optional) and a password, choose the <b>Role</b>, then press <b>Add</b>. For branch staff, tick their <b>Branches</b>.',
                'Roles: an administrator can do everything except the company profile; warehouse staff handle stock and spare parts; branch staff see only their branches; a technician does repairs and maintenance; a purchaser runs tenders, accepts Incoming sales and keeps the catalog; a sales manager answers tenders, makes sale documents and keeps the service area; a viewer can only look.',
                'Give the person their email and password in person or by a private message. They can change it later with “Forgot your password?” on the sign-in page.',
                'To change a role, press <b>Change</b>, pick the new role and press <b>Save</b>. When someone leaves, press <b>Change</b> → <b>Deactivate</b>: they are signed out of the panel and the app and can\'t sign in again; their name stays in the history. <b>Activate</b> brings them back.',
            ],
            'tip' => 'Give every employee their own account. Never share the owner’s password.',
        ],
        'stock' => [
            'title' => '6. Devices and warehouses',
            'steps' => [
                'Open <b>Locations</b>: your <b>Central warehouse</b> is already there. Press <b>Add location</b> and choose the type to add other warehouses and your branches; every branch is <b>Served by warehouse</b> (the central one by default). Add your equipment models on <b>Model catalog</b> (category and brand from the lists). A branch can also have a <b>Responsible person</b>.',
                'To receive a delivery, press <b>Receive</b>: it opens a receipt document. Fill in the <b>Date</b> (today by default), <b>Warehouse</b> and <b>Supplier INN</b>, then choose a <b>Model</b>, the <b>Quantity</b> and press <b>Add lines</b>: one line per model. Press <b>IDs</b> on the line to type or scan the serial numbers of its devices. Repeat for other models and press <b>Check</b>. <b>Save draft</b> keeps the document to finish later (<b>Edit</b> on <b>Receipts</b>); <b>Post</b> (needs the supplier INN and invoice number) puts the devices in stock. A posted receipt is locked: <b>Return to draft</b> works only while none of its devices was moved, later fixes go through a correction.',
                'Each line gets an <b>Inventory number</b> from the system (ULID); if your ERP has its own numbers, open <b>ERP numbers</b>, find each device by serial or ID and enter its <b>ERP number</b>. The <b>Serial number</b> is optional. Saved documents are listed on <b>Receipts</b> and can be printed; a number can also be changed later on the device page.',
                'For a big delivery use <b>Import</b>: download the template, fill it in Excel, upload it, check the rows and confirm. Rows with errors are skipped.',
                'On <b>Devices</b> tick devices, or open one, and choose an <b>Action</b>: transfer to another warehouse, issue to a branch, return to a warehouse (working or faulty), write off, or send back to the supplier.',
                'Every change is kept in <b>Movement log</b> and in the device\'s history: who did it and when. History can\'t be edited.',
                'Already have equipment? Open <b>Corrections</b> → <b>Opening balance</b>: choose a <b>Model</b>, <b>Quantity</b> and <b>Place</b> (a warehouse or a branch), press <b>Add lines</b> and <b>IDs</b> for the serial numbers (or <b>Load from Excel</b>: upload a file where a row is one device with its serial number, or a model with a quantity; choose what the unknown names are under <b>Match the names</b>, check the rows and press <b>Make a draft with … devices</b>), then <b>Post</b>. Missing devices go out with <b>Write-off</b>: scan each one and write the reason. Both can be saved as a draft first; a posted one goes back with <b>Return to draft</b> only while its devices were not used.',
                'To check stock, open <b>Inventory count</b> and press <b>Start a count</b> for one warehouse or branch. Scan every device you see (serial, inventory number or QR label); if a label can\'t be read, press <b>Seen</b>. Staff press <b>Send for review</b>. An administrator ticks the devices registered elsewhere that stay here and presses <b>Finish count</b>: the missing ones go into a draft write-off on <b>Corrections</b>. In a branch you can first scan the QR code of an area or spot (or choose it in <b>Area or spot</b>), then its devices: the count shows which ones stand at another place than registered, and <b>Finish count</b> corrects the ticked ones.',
                '<b>Depreciation</b> shows what your devices cost, how much value they lost and their <b>Residual value</b> for a month, <b>By category</b>, <b>By location</b> or per device; <b>Download for Excel</b> saves the list. A device loses its price × rate ÷ 12 every month, from the month after the day it was put into use. That day is filled by itself when the device is first installed at a branch; on the device page, <b>Put into use</b> → <b>Change</b> sets or corrects it. The rate comes from the category; to use your own, open the model in <b>Model catalog</b> and fill in <b>Depreciation, % per year</b>. Devices without a price, date or rate are listed under <b>Not counted</b>.',
            ],
            'tip' => 'Warehouse staff and administrators can receive and move devices; viewers only look; branch staff see only devices at their branches.',
        ],
        'branches' => [
            'title' => '7. Branches and installed base',
            'steps' => [
                'Open <b>Devices</b>: branches are grouped by region with the number of installed devices. Press <b>Add branch</b> to add one (region required, city optional).',
                'Open a branch to see its devices. On <b>Locations</b> press <b>Areas and spots</b> at the branch: every branch has a main area; add others (finance, security…) with their size and <b>Responsible person</b>, and spots inside them (lanes, rooms, desks, e.g. Kassa 3). <b>Print QR codes</b> makes a QR code for each area and spot: scan it on <b>Handover</b> to choose the place, or in the search on <b>Devices</b> to see what is there. Scanned with a phone camera, a code opens the place: its responsible person and every device there. The <b>QR code</b> button on a warehouse or branch page prints the code of the place itself.',
                'When you issue a device to a branch you can choose the area or spot and the install date (today by default). To make a person responsible, use <b>Handover</b>. To move a device to another branch, return it to a warehouse first, then issue it again.',
                '<b>Devices</b> lists every device at branches. Filter by region, branch or model; <b>Not verified for 30+ days</b> shows devices nobody has checked recently.',
                'When staff see a device in its place they press <b>Verify</b> on the device, or tick several and press <b>Verify selected</b>.',
            ],
            'tip' => 'A regional manager (on Users and roles) sees and moves only the branches, warehouses and devices of their regions.',
        ],
        'consumables' => [
            'title' => '8. Consumables',
            'steps' => [
                'Open <b>Consumables</b> and press <b>Add item</b>: <b>Category</b> (labels, price tags, receipt paper, ribbons) and its size, unit (roll, pack…), <b>Minimum</b> stock, and <b>Fits category</b>: the equipment it is for. Pick the <b>Size</b> from the pictures; for a size or type that isn’t there, use <b>Write to Ventory</b>. Add your own <b>ERP code</b> and <b>Accounting code</b> if you have them. Suppliers also see <b>Class code (MXIK)</b> and <b>Package code</b>. Models in <b>Model catalog</b> have the same codes. <b>Official name</b> is the name your accountant uses in documents.',
                'Deliveries come in with <b>Receive consumables</b> (menu <b>Receipts</b> → <b>Consumables</b>): one document with warehouse, supplier INN, invoice and a line per item (quantity, price). <b>Save draft</b> or <b>Post</b>. To move stock, tick an item and use <b>Move or issue</b>: transfer between warehouses, issue to a branch, or write off (with a reason).',
                'When issuing you can type <b>For device (serial number)</b>: the item must fit that device\'s model and the device must be installed at the branch.',
                'What is issued to a branch counts as used. Ventory shows the use per month and warns when the total stock falls below the minimum.',
            ],
            'tip' => 'Each branch on Regions and branches shows the consumables issued to it.',
        ],
        'maintenance' => [
            'title' => '9. Maintenance tests',
            'steps' => [
                'Ventory prepares maintenance templates: what is tested on each kind of equipment and how often, e.g. scales every week (thermal head, buttons, zero, reference weights). See them on <b>Maintenance templates</b>.',
                'Switch off a template you don\'t need, or press <b>Copy and change</b> to set your own steps and limits. You can also add a <b>New template</b> for a category or for specific models.',
                '<b>Maintenance</b> shows <b>Overdue</b>, <b>Due within 14 days</b> and <b>All planned</b>. Press <b>Run test</b>, answer every step and press <b>Save report</b>. Measurements pass automatically when they are within the limits. In the <b>Performed by</b> column on <b>Maintenance templates</b> press <b>Change</b> and choose <b>In-house</b> or <b>Outsourced</b>. Outsourcing needs an agreement: the supplier and the end date come from it, and after that date the tests are in-house again. <b>Monthly summary</b> on <b>Scheduled maintenance</b> shows planned and done tests per branch.',
                'For thermal printers enter the print head km on the device page with <b>Enter reading</b>. Ventory predicts the next test and warns when the head is near the end of its life. Tick <b>Part replaced</b> when the head is replaced.',
            ],
            'tip' => 'Each step shows an instruction (ⓘ), e.g. how to print the test page. Photos of test prints are kept in the Telegram storage group. Reports cannot be changed; press Print to print and sign one.',
        ],
        'service' => [
            'title' => '10. Suppliers',
            'steps' => [
                'Open <b>Suppliers</b>: search by region and model. Ventory checks what each supplier repairs and marks it <b>Authorized</b>, <b>Certified</b> or <b>Basic</b>; the best match is first.',
                'To outsource services, press <b>Request service</b> next to a supplier, tick the services each of your models needs (maintenance types, repair) and press <b>Send request</b>. The supplier ticks what it can do, sets a price for each and sends you its agreement; press <b>Accept</b> on <b>Service agreements</b>. The supplier sees model names and quantities, not your devices. After <b>Connect</b> the supplier takes your repairs and can send you sale documents. The reports stay yours.',
                'A repair shop that is not on Ventory: add it under <b>Supplier outside Ventory</b> and mark the repair steps yourself.',
                'On <b>Service requests</b> press <b>New request</b>: serial number, supplier and fault. If the supplier sends a price, approve it under <b>Waiting for you</b>. When the device is back, choose where it goes under <b>Device is back</b>: the same branch and spot, a warehouse, or write-off.',
            ],
            'tip' => 'A device sent for repair shows as “at service” in stock until it is back; the request history shows who did each step and when.',
        ],
        'parts' => [
            'title' => '11. Spare parts',
            'steps' => [
                'In the <b>Model catalog</b>, press <b>Add model</b> and choose <b>Type</b>: <b>Spare part</b>. The <b>Fits category</b> is the equipment category it fits (subcategories included); fill in the price, warranty and minimum.',
                'Receive spare parts like devices, with <b>Receipts</b>: <b>Add lines</b> for the part. Each unit gets an inventory number (ULID); the serial number is optional. Units show on <b>Devices</b>.',
                'On a device page press <b>Replace part</b>: pick the unit <b>From stock</b> and choose <b>What happens to it</b> with the removed part (to a warehouse as faulty, or written off).',
                '<b>Spare part replacements</b> lists every replacement with its cost. Tick <b>Warranty ends within 30 days</b> to see parts whose warranty is ending.',
            ],
            'tip' => 'On <b>Suppliers</b>, tick <b>May use our spare parts</b> to let a connected supplier take parts from your stock when it repairs your devices.',
        ],
        'tickets' => [
            'title' => '12. Tickets',
            'steps' => [
                'Branches ask for help with <b>Tickets</b>: press <b>New ticket</b> and choose the <b>Type</b>: a device problem (serial or inventory number), consumables or new equipment, with the quantity. On a device page, <b>Report a problem</b> opens the same form.',
                'Warehouse staff, technicians and administrators handle tickets. Press <b>Take responsibility</b> to become the responsible person, or choose someone and press <b>Assign</b>. The tabs <b>Mine</b> and <b>Nobody responsible</b> show what needs attention. A new ticket goes to the responsible person of the warehouse that serves the branch (<b>Served by warehouse</b> on the branch).',
                'Finish a ticket from its page: <b>Issue and close</b> gives consumables or devices to the branch from a warehouse; for a broken device use <b>Replace a spare part</b> or <b>Send to a supplier</b> (the ticket waits for the repair).',
                'Statuses go New → In progress → Waiting → Done, or Rejected with a reason; a closed ticket can be reopened. The <b>History</b> keeps who opened, took, assigned, commented and changed the ticket, and when.',
            ],
            'tip' => 'Branch staff see only their branches\' tickets. Print QR labels with <b>Print labels</b> (on Devices, Model catalog and Receipts): scanning one opens a page where anyone at the branch can send a request without signing in.',
        ],
        'handover' => [
            'title' => '13. Handover and employees',
            'steps' => [
                'Open <b>Employees</b>: every user is already there. Press <b>Add employee</b> for people without a login, such as cashiers and guards: name, <b>Position</b> and <b>Works at</b>.',
                'Open <b>Handover</b> and choose <b>Give</b> (from a warehouse), <b>Pass to another person</b> (same branch) or <b>Take back</b> (to a warehouse). Choose the person, scan the devices and press <b>Save</b>: the devices move at once.',
                'Do you need the person\'s confirmation? The owner ticks <b>Confirm handovers with a badge</b> on <b>Company profile</b>. The document then waits for a badge: whoever receives scans it, or on <b>Take back</b> whoever gives the devices back. Until then the devices are reserved; <b>Cancel handover</b> frees them.',
                'For badges, tick employees and press <b>Print badges</b>. A badge has a QR code and a barcode. If your company already has cards with a barcode, scan the card into <b>Badge code</b>. For a lost badge press <b>New badge code</b>.',
                'Someone is leaving? On <b>Employees</b> press <b>Take back</b> next to their devices, then deactivate them.',
            ],
            'tip' => 'The badge is like a signature: only the owner and administrators see badge codes and print badges. If a badge is lost, make a new code on the same day.',
        ],
        'language' => [
            'title' => '14. Language',
            'steps' => [
                'Choose your language at the top right: Oʻzbekcha, English, Русский, Қазақша or Тоҷикӣ. Ventory saves it to your account; Uzbek is the default. On <b>Users and roles</b> you can set the language of each team member.',
                'The mobile app uses the language of the phone.',
            ],
            'tip' => null,
        ],
        'mobile' => [
            'title' => '15. Mobile app',
            'steps' => [
                'When the Ventory mobile app is available, sign in with the same email and password.',
                'Each phone is signed in separately. <b>Sign out</b> on the Profile tab signs out only that phone.',
                'Until the company is approved, the app shows a reminder to finish the profile.',
            ],
            'tip' => null,
        ],
        'security' => [
            'title' => '16. Safety',
            'steps' => [
                'Use a password that you do not use anywhere else.',
                'Remove employees who have left on the same day.',
                'If you forget your password, press “Forgot your password?” on the sign-in page.',
            ],
            'tip' => null,
        ],
        'support' => [
            'title' => '17. Write to Ventory',
            'steps' => [
                'Press <b>Write to Ventory</b> at the top of any page and describe your question, problem or idea. Every member of your team can do this.',
                'The answer comes to <b>Messages to Ventory</b> in the menu; a number there means an unread answer. You see the requests of the whole company, other employees see their own.',
            ],
            'tip' => null,
        ],
        'sales' => [
            'title' => '18. Sales and purchases',
            'steps' => [
                'A supplier and its client can do a sale inside Ventory; both must be approved companies. To sell, Ventory first approves <b>We sell</b> on <b>Company profile</b> (see “20. Selling and service”).',
                'Selling: add what you sell to <b>Model catalog</b> and <b>Consumables</b>; describe each model in <b>Technical parameters</b>, and your clients see it in the sale. You don’t receive devices: enter the serial numbers in the sale itself. Open <b>Sales documents</b>, press <b>New sale</b> and choose the <b>Client</b>: only companies connected to you are listed (<b>Connect</b> on <b>Companies</b>, then you accept).',
                'Add models and quantities, press <b>Serial numbers</b> on each line and scan them. Add consumables by quantity. Press <b>Send to the client</b>; until the client answers, <b>Take back the sale</b> makes it a draft again.',
                'Tenders: on <b>Tenders</b> press <b>New tender</b> (or tick items in <b>Model catalog</b> or <b>Consumables</b> and press <b>Create tender</b>). List the models and consumables you need, tick the <b>Services</b> (maintenance, repair) for your installed devices with their period, write the <b>Terms of the tender</b>, tick the suppliers and press <b>Send to the suppliers</b>. Each supplier answers under its own <b>Tenders</b> with its products and two prices with VAT: one if you take all the lines it offered, one if you take only some; another model than asked is marked <b>substitute</b>. Open the tender to compare the offers side by side, press <b>Choose</b> under one supplier on each line and <b>Accept the chosen lines</b>. Chosen services become a service agreement at once; for goods the supplier presses <b>Make a sale</b>, enters the serial numbers and sends it to you. After a sale is accepted you can rate the supplier on <b>Companies</b> (<b>Rating</b>): 1–5 stars and a comment that other buyers see. Choose <b>Any supplier (open tender)</b> to publish it on <b>Open tenders</b> on the site, without your company name: any approved supplier may answer, and the one you choose is connected to you.',
                'Buying: open <b>Incoming sales</b>; a number in the menu means a sale waits for you. Check the serial numbers, choose the warehouse and which of your items each line is, then press <b>Accept</b>. The receipts are made and posted for you. To get a Telegram message about each new sale, press <b>Connect Telegram</b> there.',
                'Something is wrong? Enter the reason and press <b>Reject</b>. The seller corrects the document and sends it again.',
            ],
            'tip' => 'Accepting is final: the receipt can’t go back to draft. Compare the serial numbers with the delivery first.',
        ],
        'market' => [
            'title' => '19. Marketplace',
            'steps' => [
                'Selling: in <b>Model catalog</b> or <b>Consumables</b> open an item and tick <b>Show on Marketplace</b>. Other companies find it by category; they see its name, category, brand and <b>Technical parameters</b>, your company name, region and rating, never a price or stock.',
                'The first :months months from your first item are free, then :fee UZS per month. <b>Marketplace</b> shows until when your items are shown. To pay, use <b>Write to Ventory</b>; when the period ends, your items are hidden (still ticked) until you pay.',
                'Buying: open <b>Marketplace</b> (under <b>Partners</b>), choose <b>Equipment</b> or <b>Consumables</b> and a category, or search. Press <b>Ask for a quote</b>: a tender opens with that item and that seller chosen; set the quantity and press <b>Send to the suppliers</b>.',
                'The public site (the address without signing in) also shows approved sellers to guests: on <b>Marketplace</b> your listed items, on <b>Sellers</b> your company name, logo, region and rating. A guest never sees a phone, an email, a price or stock. <b>Hide my company from other companies</b> on <b>Company profile</b> takes you off there too.',
            ],
            'tip' => 'You may add more suppliers to the same tender to compare their prices.',
        ],
        'supply' => [
            'title' => '20. Selling and service',
            'steps' => [
                'Every company manages its equipment and buys. To work for other companies, open <b>Company profile</b> and under <b>What we do for other companies</b> tick <b>We sell</b>, <b>We provide service</b> or both, then press <b>Save</b>.',
                'Each tick goes to Ventory as a request and shows <b>Waiting for approval</b>. Once Ventory approves it (<b>Approved</b>), you may: with <b>We sell</b> list items on <b>Marketplace</b>, answer tenders on <b>Offers</b> and send <b>Sales documents</b>; with <b>We provide service</b> take <b>Repair requests</b> and offer service agreements. Approved companies are found by others in <b>Suppliers</b>.',
                'If Ventory rejects a request, the reason is shown under the tick: fix it and tick again to ask once more. Untick to stop at once; your Marketplace items are hidden.',
            ],
            'tip' => 'Until approved, you still buy: tenders, Incoming sales and the Marketplace work as before.',
        ],
    ],
];

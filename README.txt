ALIYAN ONLINE SERVICE PORTAL - SETUP

Zaroori: PHP 8.0 ya naya hosting (pdo_sqlite aur fileinfo on), aur HTTPS (SSL).
Alag MySQL database banane ki zaroorat nahi.

1. config.php kholiye aur badliye:
   SETUP_KEY  - apna lamba secret (zaroori)
   KENDRA_ID  - Maha e-Seva Kendra ID. Khali rahega to logo nahi dikhega.
   CONTACT    - phone aur address
2. Hosting ke File Manager mein public_html mein zip upload karke Extract kijiye.
3. Browser mein  https://aapka-domain/admin.php  kholiye.
   Setup key, Admin User ID aur password (10+ characters) dalkar admin banaiye.
4. Admin > Add Service mein apni services aur fee rakhiye, baaki hata dijiye.
5. Admin > Type Notice se notice likhiye.

SECURITY (live karne se pehle zaroor)
- https://aapka-domain/data/portal.sqlite kholkar dekhiye. File DOWNLOAD NAHI honi chahiye.
  Agar download ho jaye (jaise Nginx hosting), to DATA_DIR ko public_html ke bahar rakhiye:
  config.php mein  const DATA_DIR = '/home/USERNAME/portal_data';
- data folder ka backup har hafte lijiye. Usme saara data aur documents hain.
- Customers ke documents sensitive hain: admin password kisi ko na dein,
  aur ek developer se security check karwa lein.

FLOW
Register > Admin approve > Customer login (User ID = mobile) > Apply + documents >
Admin payment QR + amount > Customer UTR + screenshot > Admin remark,
Send Back / Approve / Reject > Admin certificate upload > Customer download.

Isme OTP / SMS nahi hai. Password bhoolne par admin temporary password banata hai.

# Registration

Users signing up: an **account** (username, email, name, password), its **profile** (gender,
birth date, where they live, postal code), the profile's **phones** and the account's
**qualifications**, all entered in one form, `registration`.

Where they live comes from fedale/geo-italy: the region, then a province of that region, then a
municipality of that province. Installing this package from the catalog installs
fedale/geo-italy first when the instance doesn't have it.

The form asks for the municipality, at least one phone, and the acceptance of the terms. Labels
are in English, with an Italian translation.

Since 1.1.0:

- **A role, `ROLE_REGISTRAR`**, installed assigned to no one: it reads, creates and updates the
  accounts and profiles, and keeps their phones and qualifications. Give it to the members who
  register users.
- **A section of the home page, Registration**: the form, then the accounts. The profiles,
  phones and qualifications are hidden from the home page, as they're reached through an
  account.

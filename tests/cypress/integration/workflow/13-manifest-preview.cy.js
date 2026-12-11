// <reference types="cypress" />

/**
 * The preview shown after reading a package on the "Submit an extension" page: the extension
 * types read the same as the form's checkboxes ("Component", not the stored value "com").
 */

describe('New listing: package preview', { testIsolation: false }, () => {
  const timestamp = Date.now()

  const user = {
    name: 'JED Test Preview',
    username: `jed-preview-${timestamp}`,
    password: 'TestPassw0rd!1',
    email: `jed-preview-${timestamp}@example.test`,
  }

  it('registers and logs in a user', () => {
    cy.clearCookies()
    cy.visit('index.php?option=com_users&view=registration')
    cy.get('#jform_name').type(user.name)
    cy.get('#jform_username').type(user.username)
    cy.get('#jform_password1').type(user.password)
    cy.get('#jform_password2').type(user.password)
    cy.get('#jform_email1').type(user.email)
    cy.get('#member-registration button[type=submit]').click()

    cy.clearCookies()
    cy.doFrontendLogin(user.username, user.password, false)
  })

  it('shows the readable extension types of an uploaded package', () => {
    cy.visit('index.php?option=com_jed&view=newextension')

    // The input is hidden; the drop zone in front of it opens it
    cy.get('#newextension-file-input').selectFile('tests/cypress/fixtures/packages/pkg_jedpreviewtest.zip', { force: true })
    cy.get('#newextension-upload-read').should('be.visible').click()

    cy.get('#newextension-upload-result dl', { timeout: 20000 }).within(() => {
      cy.contains('dd', 'JED Preview Test Package')
      cy.get('dd').last().invoke('text').should('eq', 'Component, Plugin')
    })
  })
})

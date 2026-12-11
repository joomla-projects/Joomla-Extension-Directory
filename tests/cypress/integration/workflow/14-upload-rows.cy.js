// <reference types="cypress" />

/**
 * The repeatable screenshot and file rows of the listing form show only what a developer fills
 * in: the database id stays hidden, and screenshots keep the order of their rows (#187).
 */

describe('Listing form: screenshot and file rows', { testIsolation: false }, () => {
  const timestamp = Date.now()

  const user = {
    name: 'JED Test Upload Rows',
    username: `jed-rows-${timestamp}`,
    password: 'TestPassw0rd!1',
    email: `jed-rows-${timestamp}@example.test`,
  }

  // Every visible field of a row is named by a label
  const expectLabelledRow = (row) => {
    cy.wrap(row).find('input, select, textarea').filter(':visible').each(($field) => {
      cy.wrap(row).find(`label[for="${$field.attr('id')}"]`).should('exist')
    })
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

  it('shows no id or ordering box in a new screenshot row', () => {
    cy.visit('index.php?option=com_jed&view=newextension')
    cy.contains('.newextension-picker a', 'Fill in the form by hand').click()

    cy.contains('button[role=tab]', 'Media').click()
    cy.get('joomla-field-subform[name="jform[images]"]').find('.group-add').first().click()

    cy.get('[name^="jform[images]"][name$="[id]"]').should('have.attr', 'type', 'hidden')
    cy.get('[name^="jform[images]"][name$="[ordering]"]').should('not.exist')
    cy.get('joomla-field-subform[name="jform[images]"]').find('.subform-repeatable-group').first().then(expectLabelledRow)
  })

  it('shows no id box in a new file row', () => {
    cy.contains('button[role=tab]', 'Files').click()
    cy.get('joomla-field-subform[name="jform[files]"]').find('.group-add').first().click()

    cy.get('[name^="jform[files]"][name$="[id]"]').should('have.attr', 'type', 'hidden')
    cy.get('joomla-field-subform[name="jform[files]"]').find('.subform-repeatable-group').first().then(expectLabelledRow)
  })
})
